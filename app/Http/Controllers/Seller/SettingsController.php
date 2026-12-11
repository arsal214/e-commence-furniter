<?php

namespace App\Http\Controllers\Seller;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Rules\ImageSpec;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/** Seller Center: how a store ships and takes returns, and how it looks to shoppers. */
class SettingsController extends Controller
{
    public const HANDLING = [1 => '1 business day', 2 => '2 business days', 3 => '3 business days', 5 => '5 business days', 10 => 'Made to order (up to 2 weeks)'];
    public const RETURN_WINDOWS = [14, 30, 60];

    public function settings(Request $request)
    {
        $seller = $request->user()->seller;

        return view('seller.center.settings', ['seller' => $seller, 'handling' => self::HANDLING, 'windows' => self::RETURN_WINDOWS,
            'blocks' => \App\Models\SellerBlock::with('user:id,name,email')->where('seller_id', $seller->id)->latest()->get()]);
    }

    public function saveSettings(Request $request)
    {
        $data = $request->validate([
            'handling_days' => ['required', 'integer', Rule::in(array_keys(self::HANDLING))],
            'return_window_days' => ['required', 'integer', Rule::in(self::RETURN_WINDOWS)],
            'return_shipping_payer' => ['required', Rule::in(['buyer', 'seller'])],
            'low_stock_at' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'pickup_city' => ['nullable', 'string', 'max:120'],
        ]);
        $data['low_stock_at'] ??= 3;
        $data['email_prefs'] = collect(\App\Models\Seller::EMAIL_CHOICES)->mapWithKeys(fn ($l, $k) => [$k => in_array($k, (array) $request->input('emails', []), true)])->all();

        $request->user()->seller->update($data);

        return redirect()->route('seller.settings')->with('status', 'Settings saved. Shoppers see them on your product pages.');
    }

    /** Up to 10 saved message replies, each a short title and its text. Empty rows are dropped. */
    public function saveReplies(Request $request)
    {
        $data = $request->validate(['replies' => ['array', 'max:10'], 'replies.*.title' => ['nullable', 'string', 'max:40'], 'replies.*.text' => ['nullable', 'string', 'max:1000']]);
        $replies = collect($data['replies'] ?? [])->filter(fn ($r) => trim($r['text'] ?? '') !== '')
            ->map(fn ($r) => ['title' => trim($r['title'] ?? '') ?: \Illuminate\Support\Str::limit(trim($r['text']), 30), 'text' => trim($r['text'])])->values()->all();
        $request->user()->seller->update(['saved_replies' => $replies]);

        return redirect()->route('seller.settings')->with('status', count($replies) . ' saved ' . \Illuminate\Support\Str::plural('reply', count($replies)) . '. Use them from Messages.');
    }

    /** Blocks a buyer who has ordered from or messaged this store (so the form cannot be used to test emails). */
    public function block(Request $request)
    {
        $seller = $request->user()->seller;
        $data = $request->validate(['email' => ['required', 'email', 'max:255'], 'reason' => ['nullable', 'string', 'max:200']]);
        $user = \App\Models\User::where('email', $data['email'])->first();
        $known = $user && $user->id !== $seller->user_id && (\App\Models\Order::where('user_id', $user->id)->whereHas('items', fn ($i) => $i->where('seller_id', $seller->id))->exists()
            || \App\Models\Conversation::where('seller_id', $seller->id)->where('buyer_id', $user->id)->exists());
        if (! $known) {
            return back()->withInput()->withErrors(['email' => 'You can block buyers who have ordered from you or messaged you. Check the email on their order.']);
        }
        \App\Models\SellerBlock::firstOrCreate(['seller_id' => $seller->id, 'user_id' => $user->id], ['reason' => $data['reason'] ?? null]);

        return redirect()->route('seller.settings')->with('status', "Blocked {$user->email}. They can no longer buy, bid, make offers or message your store.");
    }

    public function unblock(Request $request, \App\Models\SellerBlock $block)
    {
        abort_unless($block->seller_id === $request->user()->seller->id, 404);
        $block->delete();

        return redirect()->route('seller.settings')->with('status', 'Buyer unblocked.');
    }

    /** Vacation mode: listings leave search and carts until the seller turns it off or the end date passes. */
    public function vacation(Request $request)
    {
        $data = $request->validate([
            'vacation_message' => ['nullable', 'string', 'max:300'],
            'vacation_until' => ['nullable', 'date', 'after_or_equal:today'],
        ]);
        $on = $request->boolean('vacation_mode');
        $request->user()->seller->update([
            'vacation_mode' => $on,
            'vacation_message' => filled($data['vacation_message'] ?? null) ? trim($data['vacation_message']) : null,
            'vacation_until' => $on ? ($data['vacation_until'] ?? null) : null,
        ]);

        return redirect()->route('seller.settings')->with('status', $on ? 'Vacation mode is on. Your listings are hidden from shoppers.' : 'Welcome back! Your listings are visible again.');
    }

    public function addSection(Request $request)
    {
        $seller = $request->user()->seller;
        $data = $request->validate(['name' => ['required', 'string', 'max:60', Rule::unique('store_sections', 'name')->where('seller_id', $seller->id)]]);
        abort_if($seller->sections()->count() >= 50, 422, 'Up to 50 sections.');
        $seller->sections()->create(['name' => trim($data['name']), 'sort_order' => $seller->sections()->count()]);

        return back()->with('status', 'Section added. Choose it on your listings.');
    }

    public function deleteSection(Request $request, \App\Models\StoreSection $section)
    {
        abort_unless($section->seller_id === $request->user()->seller->id, 404);
        $section->delete(); // listings keep selling, just without a section

        return back()->with('status', 'Section deleted.');
    }

    public function storefront(Request $request)
    {
        return view('seller.center.storefront', ['seller' => $request->user()->seller]);
    }

    public function saveStorefront(Request $request)
    {
        $seller = $request->user()->seller;
        $data = $request->validate([
            'about' => ['nullable', 'string', 'max:1000'],
            'logo' => ['nullable', new ImageSpec('logo')],
            'remove_logo' => ['nullable', 'boolean'],
        ]);

        $attrs = ['about' => filled($data['about'] ?? null) ? trim($data['about']) : null];

        if ($request->hasFile('logo')) {
            $old = $seller->logo;
            $attrs['logo'] = $request->file('logo')->store('logos', 'public');
            $old && Storage::disk('public')->delete($old);
        } elseif ($request->boolean('remove_logo') && $seller->logo) {
            Storage::disk('public')->delete($seller->logo);
            $attrs['logo'] = null;
        }

        $seller->update($attrs);

        return redirect()->route('seller.storefront')->with('status', 'Storefront saved.');
    }
}
