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
        return view('seller.center.settings', ['seller' => $request->user()->seller, 'handling' => self::HANDLING, 'windows' => self::RETURN_WINDOWS]);
    }

    public function saveSettings(Request $request)
    {
        $data = $request->validate([
            'handling_days' => ['required', 'integer', Rule::in(array_keys(self::HANDLING))],
            'return_window_days' => ['required', 'integer', Rule::in(self::RETURN_WINDOWS)],
            'return_shipping_payer' => ['required', Rule::in(['buyer', 'seller'])],
            'low_stock_at' => ['nullable', 'integer', 'min:0', 'max:1000'],
        ]);
        $data['low_stock_at'] ??= 3;

        $request->user()->seller->update($data);

        return redirect()->route('seller.settings')->with('status', 'Settings saved. Shoppers see them on your product pages.');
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
