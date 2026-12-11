<?php

namespace App\Http\Controllers;

use App\Services\EmailCodeService;
use App\Support\AccountViews;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class AccountController extends Controller
{
    public function show(Request $request, string $tab = 'overview')
    {
        abort_unless(array_key_exists($tab, AccountViews::TABS), 404);

        // A store owner's home is Seller Center; the other account tabs (settings, addresses, ...) stay reachable.
        if ($tab === 'overview' && $request->user()->isSeller()) {
            return redirect('/seller');
        }

        return view('account.page', AccountViews::build($request->user(), $tab));
    }

    /** A signed-in shopper asks a seller for a refund. The seller can refund at once; if they decline, staff decide. */
    public function requestRefund(Request $request, \App\Services\DisputeService $disputes)
    {
        $data = $request->validate([
            'order' => 'required|string|max:40', 'seller' => 'required|string|max:40',
            'reason' => 'required|in:' . implode(',', array_keys(\App\Services\DisputeService::REASONS)), 'details' => 'required|string|min:10|max:1500',
        ], ['details.min' => 'Tell the seller a little more (at least 10 characters).']);

        $order = \App\Models\Order::where('user_id', $request->user()->id)->where('tracking_number', strtoupper(trim($data['order'])))->firstOrFail();
        $id = \App\Models\Seller::idFromRef($data['seller']);
        abort_unless($id, 404);
        abort_unless($order->items()->where('seller_id', $id)->exists(), 404);

        $result = $disputes->open($order, $id, $order->email, $data['reason'], trim(strip_tags($data['details'])));

        return redirect('/my-account/returns')->with(is_string($result) ? 'error' : 'success', is_string($result) ? $result : 'Your refund request was sent to the seller. You will get an email when it is answered.');
    }

    /** Cancel before shipping: a claim the seller answers by refunding (cancel) or declining (it already shipped). */
    public function requestCancel(Request $request, \App\Services\DisputeService $disputes)
    {
        $data = $request->validate(['order' => 'required|string|max:40', 'seller' => 'required|string|max:40', 'details' => 'nullable|string|max:500']);
        $order = \App\Models\Order::where('user_id', $request->user()->id)->where('tracking_number', strtoupper(trim($data['order'])))->firstOrFail();
        $id = \App\Models\Seller::idFromRef($data['seller']);
        abort_unless($id && \App\Models\Shipment::where('order_id', $order->id)->where('seller_id', $id)->where('status', 'pending')->exists(), 404);

        $result = $disputes->open($order, $id, $order->email, \App\Services\DisputeService::CANCEL, trim(strip_tags($data['details'] ?? '')) ?: 'Please cancel this order before it ships.');

        return redirect('/my-account/orders')->with(is_string($result) ? 'error' : 'success', is_string($result) ? $result : 'Cancellation requested. The seller will refund you, or tell you if it has already shipped.');
    }

    /** The buyer sent an accepted return back and gives its tracking number. */
    /** Printable receipt for one of the buyer's paid orders. */
    public function receipt(Request $request, string $tracking)
    {
        $order = $request->user()->orders()->where('tracking_number', $tracking)->where('payment_status', 'paid')->firstOrFail();

        return view('print.order', ['order' => $order, 'items' => $order->items()->with('seller')->get(), 'seller' => null, 'slip' => false,
            'prices' => true, 'masked' => (bool) $order->registry_id, 'back' => route('account', 'orders')]);
    }

    public function returnShipped(Request $request, \App\Models\Dispute $dispute, \App\Services\DisputeService $disputes)
    {
        abort_unless($dispute->user_id === $request->user()->id && $dispute->status === 'open' && $dispute->return_status === 'awaiting_return', 404);
        $data = $request->validate(['tracking' => ['required', 'string', 'max:60', 'regex:/^[A-Za-z0-9 -]+$/']]);
        $disputes->shippedBack($dispute, strtoupper(trim($data['tracking'])));

        return redirect('/my-account/orders')->with('success', 'Thanks. The seller will refund you when the item arrives.');
    }

    public function profile(Request $request, EmailCodeService $codes)
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email:rfc', 'max:255', 'unique:users,email,' . $user->id],
        ]);

        $user->forceFill(['name' => $data['name']])->save();
        if (strcasecmp($data['email'], $user->email) === 0) {
            return redirect('/my-account/settings')->with('success', 'Your details were saved.');
        }

        // The email is the key to the account, so the current inbox must approve the change.
        // The new inbox gets its own code, so a typo or someone else's address cannot become the account email.
        $newCode = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $request->session()->put('email_change', ['email' => $data['email'], 'until' => now()->addMinutes(EmailCodeService::TTL_MINUTES)->timestamp,
            'new_hash' => Hash::make($newCode), 'tries' => 0]);
        $codes->issue($user, 'someone asked to change the email on your account to ' . $data['email'] . '. If that was you, enter this code:');
        \Illuminate\Support\Facades\Mail::to($data['email'])->send(new \App\Mail\SellerVerifyCodeMail($user, $newCode, 'use this code to confirm this is your new email for your Peyton Ghalib account:'));

        return redirect('/my-account/settings#email-change')->with('success', 'We sent a 6-digit code to ' . $user->email . '. Enter it to confirm the new email.');
    }

    public function confirmEmail(Request $request, EmailCodeService $codes)
    {
        $user = $request->user();
        $pending = $request->session()->get('email_change');
        if (! $pending || $pending['until'] < time()) {
            $request->session()->forget('email_change');

            return redirect('/my-account/settings')->withErrors(['code' => 'That request expired. Enter the new email again.']);
        }
        if (\App\Models\User::where('email', $pending['email'])->whereKeyNot($user->id)->exists()) {
            $request->session()->forget('email_change');

            return redirect('/my-account/settings')->withErrors(['email' => 'That email is already used by another account.']);
        }

        if (! Hash::check(preg_replace('/\s+/', '', (string) $request->input('new_code')), $pending['new_hash'])) {
            if (++$pending['tries'] >= EmailCodeService::MAX_ATTEMPTS) {
                $request->session()->forget('email_change');

                return redirect('/my-account/settings')->withErrors(['new_code' => 'Too many wrong tries. Enter the new email again.']);
            }
            $request->session()->put('email_change', $pending);

            return redirect('/my-account/settings#email-change')->withErrors(['new_code' => 'The code sent to your new email is not right.']);
        }

        $result = $codes->check($user, preg_replace('/\s+/', '', (string) $request->input('code')));
        if ($result !== 'ok') {
            return redirect('/my-account/settings#email-change')->withErrors(['code' => [
                'wrong' => 'The code sent to your current email is not right.', 'expired' => 'That code expired. Enter the new email again.', 'locked' => 'Too many wrong tries. Enter the new email again.',
            ][$result]]);
        }

        // Both inboxes proved: the new address is verified.
        $old = $user->email;
        $user->forceFill(['email' => $pending['email'], 'email_verified_at' => now()])->save();
        \App\Mail\EmailChangedMail::notify($request, $user, $old);
        $request->session()->forget('email_change');

        return redirect('/my-account/settings')->with('success', 'Your email was changed to ' . $pending['email'] . '.');
    }

    public function password(Request $request)
    {
        $user = $request->user();
        $data = $request->validate(['current_password' => ['required', 'string'], 'password' => ['required', 'confirmed', Password::min(8)]]);

        if (! Hash::check($data['current_password'], $user->password)) {
            return back()->withErrors(['current_password' => 'Your current password is not right.']);
        }
        $user->forceFill(['password' => $data['password'], 'must_reset_password' => false])->save();
        \App\Mail\PasswordChangedMail::notify($request, $user);

        return redirect('/my-account/settings')->with('success', 'Your password was changed.');
    }

    public function notifications(Request $request)
    {
        $request->user()->forceFill(['marketing_opt_out_at' => $request->boolean('marketing') ? null : now()])->save();

        return redirect()->back(302, [], '/my-account/settings')->with('success', 'Your email choices were saved.');
    }

    private const MAX_ADDRESSES = 10;

    public function addAddress(Request $request)
    {
        $us = config('checkout.countries.US');
        $data = $request->validate([
            'label' => ['required', 'string', 'max:30'], 'name' => ['required', 'string', 'max:120'], 'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['required', 'string', 'max:160'], 'address2' => ['nullable', 'string', 'max:80'], 'city' => ['required', 'string', 'max:80'],
            'state' => ['required', 'string', \Illuminate\Validation\Rule::in(array_keys($us['subdivisions']))],
            'zip' => ['required', 'string', 'regex:' . $us['postal_regex']], 'is_default' => ['nullable', 'boolean'],
        ], ['state.in' => 'Choose a valid US state.', 'zip.regex' => 'Enter a valid US ZIP code.']);
        $user = $request->user();

        if ($user->addresses()->count() >= self::MAX_ADDRESSES) {
            return back()->with('error', 'You can save up to ' . self::MAX_ADDRESSES . ' addresses. Remove one first.')->withInput();
        }

        \Illuminate\Support\Facades\DB::transaction(function () use ($user, $data, $request) {
            $default = $request->boolean('is_default') || ! $user->addresses()->exists();
            $default && $user->addresses()->update(['is_default' => false]);
            $user->addresses()->create(['is_default' => $default] + $data);
        });

        return redirect('/my-account/wallet')->with('success', 'Address saved.');
    }

    public function defaultAddress(Request $request, int $address)
    {
        $user = $request->user();
        $address = $user->addresses()->findOrFail($address);
        \Illuminate\Support\Facades\DB::transaction(function () use ($user, $address) {
            $user->addresses()->update(['is_default' => false]);
            $address->update(['is_default' => true]);
        });

        return redirect('/my-account/wallet')->with('success', 'Default address updated.');
    }

    public function deleteAddress(Request $request, int $address)
    {
        $user = $request->user();
        $address = $user->addresses()->findOrFail($address);
        $wasDefault = $address->is_default;
        $address->delete();
        $wasDefault && $user->addresses()->latest('id')->first()?->update(['is_default' => true]);

        return redirect('/my-account/wallet')->with('success', 'Address removed.');
    }

    /** Follow or unfollow a live store. */
    public function follow(Request $request, string $slug)
    {
        $seller = \App\Models\Seller::live()->where('slug', $slug)->firstOrFail();
        $existing = \App\Models\StoreFollow::where('user_id', $request->user()->id)->where('seller_id', $seller->id);

        if ($existing->exists()) {
            $existing->delete();
            $msg = "You unfollowed {$seller->store_name}.";
        } else {
            \App\Models\StoreFollow::firstOrCreate(['user_id' => $request->user()->id, 'seller_id' => $seller->id]);
            $msg = "You are following {$seller->store_name}.";
        }

        return back()->with('success', $msg);
    }
}
