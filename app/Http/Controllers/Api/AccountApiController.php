<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Models\Seller;
use App\Services\MessageService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password as PasswordRule;

/** Account, password and message endpoints for the app. */
class AccountApiController extends Controller
{
    public function me(Request $request)
    {
        return MobileController::userPayload($request->user());
    }

    public function update(Request $request)
    {
        $d = $request->validate(['name' => ['required', 'string', 'min:2', 'max:255']]);
        $request->user()->update(['name' => trim($d['name'])]);

        return MobileController::userPayload($request->user()->fresh());
    }

    public function password(Request $request)
    {
        $d = $request->validate(['current_password' => ['required', 'string'], 'password' => ['required', 'string', PasswordRule::min(8)]]);
        $user = $request->user();
        if (! Hash::check($d['current_password'], $user->password)) {
            return response()->json(['message' => 'Your current password is not right.'], 422);
        }
        $user->forceFill(['password' => Hash::make($d['password']), 'must_reset_password' => false])->save();
        // Other phones signed in with the old password are signed out.
        $user->tokens()->where('id', '!=', $user->currentAccessToken()->id)->delete();

        return MobileController::userPayload($user->fresh());
    }

    /** Emails the website's reset link. Same answer for any address, so it cannot be used to find who has an account. */
    public function forgot(Request $request)
    {
        $d = $request->validate(['email' => ['required', 'email']]);
        Password::sendResetLink(['email' => $d['email']]);

        return ['message' => 'If that email has an account, a reset link is on its way.'];
    }

    public function destroy(Request $request, AccountController $accounts)
    {
        $user = $request->user();
        $social = $user->google_id || $user->apple_id; // signed up with Google / Apple: they have no password to type
        $request->validate(['confirm' => ['required', 'in:DELETE'], 'current_password' => [$social ? 'nullable' : 'required', 'string']], ['confirm.in' => 'Type DELETE in capital letters to confirm.']);
        if (! $social && ! Hash::check((string) $request->input('current_password'), $user->password)) {
            return response()->json(['message' => 'Your password is not right.'], 422);
        }
        if ($why = $accounts->deleteBlocker($user)) {
            return response()->json(['message' => $why], 422);
        }
        $accounts->eraseAccount($user);

        return response()->noContent();
    }

    private const MAX_ADDRESSES = 10;

    public function addresses(Request $request)
    {
        return $request->user()->addresses()->orderByDesc('is_default')->latest('id')->get(['id', 'label', 'name', 'phone', 'address', 'address2', 'city', 'state', 'zip', 'is_default']);
    }

    /** Same rules as the website's address book (US addresses, up to 10, the first one is the default). */
    public function addAddress(Request $request)
    {
        $us = config('checkout.countries.US');
        $request->merge(['state' => \App\Support\UsState::code($request->input('state'), $us['subdivisions'])]);
        $d = $request->validate([
            'label' => ['required', 'string', 'max:30'], 'name' => ['required', 'string', 'max:120'], 'phone' => ['nullable', 'string', 'max:30'],
            'address' => ['required', 'string', 'max:160'], 'address2' => ['nullable', 'string', 'max:80'], 'city' => ['required', 'string', 'max:80'],
            'state' => ['required', 'string', Rule::in(array_keys($us['subdivisions']))],
            'zip' => ['required', 'string', 'regex:' . $us['postal_regex']], 'is_default' => ['nullable', 'boolean'],
        ], ['state.in' => 'Choose a valid US state.', 'zip.regex' => 'Enter a valid US ZIP code.']);
        $user = $request->user();
        if ($user->addresses()->count() >= self::MAX_ADDRESSES) {
            return response()->json(['message' => 'You can save up to ' . self::MAX_ADDRESSES . ' addresses. Remove one first.'], 422);
        }
        $a = DB::transaction(function () use ($user, $d, $request) {
            $default = $request->boolean('is_default') || ! $user->addresses()->exists();
            $default && $user->addresses()->update(['is_default' => false]);

            return $user->addresses()->create(['is_default' => $default] + $d);
        });

        return response()->json(['id' => $a->id], 201);
    }

    public function defaultAddress(Request $request, int $id)
    {
        $user = $request->user();
        $a = $user->addresses()->findOrFail($id);
        DB::transaction(function () use ($user, $a) {
            $user->addresses()->update(['is_default' => false]);
            $a->update(['is_default' => true]);
        });

        return ['ok' => true];
    }

    public function deleteAddress(Request $request, int $id)
    {
        $user = $request->user();
        $a = $user->addresses()->findOrFail($id);
        $wasDefault = $a->is_default;
        $a->delete();
        $wasDefault && $user->addresses()->latest('id')->first()?->update(['is_default' => true]);

        return response()->noContent();
    }

    /** Every conversation the person is in: as a shopper, and as the owner of a store. */
    public function conversations(Request $request)
    {
        $user = $request->user();
        $sellerId = $user->seller?->id;
        return Conversation::with(['seller:id,store_name', 'buyer:id,name', 'lastMessage'])
            ->where(fn ($q) => $q->where('buyer_id', $user->id)->when($sellerId, fn ($w) => $w->orWhere('seller_id', $sellerId)))
            ->whereNotIn('seller_id', DB::table('buyer_blocks')->where('user_id', $user->id)->pluck('seller_id')->all() ?: [0])
            ->orderByDesc('last_message_at')->limit(100)->get()
            ->map(function ($c) use ($user) {
                $side = $this->side($c, $user);

                return ['id' => $c->id, 'with' => $side === 'buyer' ? ($c->seller?->store_name ?: 'Peyton Ghalib support') : $c->buyer?->name,
                    'last' => $c->lastMessage?->body, 'at' => $c->last_message_at?->toDateTimeString(), 'unread' => $c->unreadFor($side)->count(), 'role' => $side];
            });
    }

    public function messages(Request $request, MessageService $messages, int $id)
    {
        $c = $this->mine($request, $id);
        $side = $this->side($c, $request->user());
        $messages->markRead($c, $side);

        return $c->messages()->orderBy('id')->limit(200)->get()->map(fn ($m) => ['id' => $m->id, 'mine' => $m->from === $side, 'body' => $m->body, 'at' => $m->created_at->toDateTimeString()]);
    }

    public function send(Request $request, MessageService $messages, int $id)
    {
        $d = $request->validate(['body' => ['required', 'string', 'max:' . MessageService::MAX_LENGTH]]);
        $c = $this->mine($request, $id);
        $result = $messages->send($c, $this->side($c, $request->user()), $request->user(), $d['body']);

        return $result === true ? ['ok' => true] : response()->json(['message' => $result], 422);
    }

    /** Block the store of one of my chats. */
    public function block(Request $request, int $id)
    {
        $c = $this->mine($request, $id);
        abort_unless($c->seller_id && $c->buyer_id === $request->user()->id, 422, 'Only a shopper can block a store.');
        DB::table('buyer_blocks')->updateOrInsert(['user_id' => $request->user()->id, 'seller_id' => $c->seller_id], ['updated_at' => now(), 'created_at' => now()]);

        return ['ok' => true];
    }

    public function blocks(Request $request)
    {
        return DB::table('buyer_blocks')->join('sellers', 'sellers.id', '=', 'buyer_blocks.seller_id')->where('buyer_blocks.user_id', $request->user()->id)
            ->orderBy('sellers.store_name')->get(['sellers.id', 'sellers.store_name as name']);
    }

    public function unblock(Request $request, int $seller)
    {
        DB::table('buyer_blocks')->where('user_id', $request->user()->id)->where('seller_id', $seller)->delete();

        return ['ok' => true];
    }

    /** "Report": a person flags a chat to staff (App Store and Google Play require a way to report user content). */
    public function report(Request $request, int $id)
    {
        $d = $request->validate(['reason' => ['required', 'string', 'max:500']]);
        $c = $this->mine($request, $id);
        $last = $c->messages()->orderByDesc('id')->limit(5)->get(['from', 'body'])->map(fn ($m) => "[{$m->from}] {$m->body}")->implode("\n");
        try {
            \Illuminate\Support\Facades\Mail::raw("Conversation #{$c->id} reported by user #{$request->user()->id}.\nReason: {$d['reason']}\n\nLast messages:\n{$last}", fn ($m) => $m->to(config('mail.contact_to') ?: config('mail.from.address'))->subject("Reported chat #{$c->id}"));
        } catch (\Throwable $e) {
            \Log::warning('Report email failed: ' . $e->getMessage());
        }

        return ['ok' => true];
    }

    /** A shopper writes to a store ("Message seller" on a product). */
    public function start(Request $request, MessageService $messages)
    {
        $d = $request->validate(['seller' => ['required', 'string', 'max:120'], 'body' => ['required', 'string', 'max:' . MessageService::MAX_LENGTH]]);
        $seller = Seller::live()->where('slug', $d['seller'])->firstOrFail();
        abort_if($seller->user_id === $request->user()->id, 403, "You can't message your own store.");
        $c = $messages->open($request->user(), $seller);
        $result = $messages->send($c, 'buyer', $request->user(), $d['body']);

        return $result === true ? ['id' => $c->id] : response()->json(['message' => $result], 422);
    }

    private function side(Conversation $c, $user): string
    {
        return $c->buyer_id === $user->id ? 'buyer' : 'seller';
    }

    private function mine(Request $request, int $id): Conversation
    {
        $user = $request->user();
        $sellerId = $user->seller?->id;

        return Conversation::where('id', $id)->where(fn ($q) => $q->where('buyer_id', $user->id)->when($sellerId, fn ($w) => $w->orWhere('seller_id', $sellerId)))->firstOrFail();
    }
}
