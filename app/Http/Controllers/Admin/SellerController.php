<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\SellerNoticeMail;
use App\Models\Seller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

class SellerController extends Controller
{
    public const DOCUMENTS = ['registration', 'address_proof', 'id_front', 'id_back', 'ein_letter'];
    protected const WEBMAIL = ['gmail.com', 'yahoo.com', 'outlook.com', 'hotmail.com', 'aol.com', 'icloud.com', 'mail.com', 'proton.me', 'protonmail.com'];

    public function index(Request $request)
    {
        return view('admin.market', ['page' => 'sellers', 'heading' => 'Seller approvals'] + \App\Support\AdminViews::sellers($request));
    }

    public const TABS = ['info' => 'Store info', 'stats' => 'Stats', 'products' => 'Products', 'orders' => 'Orders', 'payouts' => 'Payouts', 'disputes' => 'Disputes', 'manage' => 'Store management'];

    public function show(Request $request, Seller $seller)
    {
        $tab = array_key_exists((string) $request->query('tab'), self::TABS) ? $request->query('tab') : 'info';
        $data = ['page' => 'seller', 'heading' => 'Seller · ' . ($seller->store_name ?: $seller->owner_name), 'seller' => $seller, 'tab' => $tab];

        if ($tab === 'info') {
            app(\App\Services\SellerVerification::class)->refresh($seller);
            $data += \App\Support\AdminViews::seller($seller);
        } elseif ($tab === 'disputes') {
            $data += \App\Support\AdminViews::disputes($request, $seller->id);
            $data['dispTabs'] = [];
        } elseif ($tab !== 'manage') {
            $data += \App\Support\AdminStoreTabs::{$tab}($seller);
        }

        return view('admin.market', $data);
    }

    /** Staff fix a store's details for the seller. Every change is in the audit log. */
    public function update(Request $request, Seller $seller)
    {
        $data = $request->validate([
            'store_name' => ['required', 'string', 'max:80', 'unique:sellers,store_name,' . $seller->id],
            'about' => ['nullable', 'string', 'max:1000'],
            'business_phone' => ['nullable', 'string', 'max:30'],
            'handling_days' => ['required', 'integer', \Illuminate\Validation\Rule::in(array_keys(\App\Http\Controllers\Seller\SettingsController::HANDLING))],
            'return_window_days' => ['required', 'integer', \Illuminate\Validation\Rule::in(\App\Http\Controllers\Seller\SettingsController::RETURN_WINDOWS)],
            'vacation_message' => ['nullable', 'string', 'max:300'],
        ]);
        $seller->fill($data + ['vacation_mode' => $request->boolean('vacation_mode')]);
        if (! $seller->vacation_mode) {
            $seller->vacation_until = null;
        }
        $changed = array_keys($seller->getDirty());
        $seller->save();
        if ($changed) {
            \App\Models\AdminAction::log('seller.edit', $seller, $seller->store_name . ': changed ' . implode(', ', $changed));
        }

        return redirect()->route('admin.sellers.show', [$seller, 'tab' => 'manage'])->with('success', 'Store saved.');
    }

    public function decide(Request $request, Seller $seller)
    {
        $data = $request->validate([
            'action' => 'required|in:approve,request_info,reject,suspend,reinstate',
            'note' => ['nullable', 'string', 'max:1000', 'required_if:action,request_info,reject,suspend', 'min:5'],
        ], ['note.required_if' => 'Write a note for the seller. It is sent by email.', 'note.min' => 'Write a note for the seller. It is sent by email.']);

        $result = DB::transaction(function () use ($data, $seller) {
            $locked = Seller::with('user')->whereKey($seller->id)->lockForUpdate()->firstOrFail();

            // A live store can be suspended, and only a suspended one reinstated.
            if (in_array($data['action'], ['suspend', 'reinstate'], true)) {
                $from = $data['action'] === 'suspend' ? 'approved' : 'suspended';
                if ($locked->status !== $from) {
                    return ['error' => 'This store is ' . str_replace('_', ' ', $locked->status) . ', so it cannot be ' . ($data['action'] === 'suspend' ? 'suspended' : 'reinstated') . '.'];
                }
                $locked->update(['status' => $data['action'] === 'suspend' ? 'suspended' : 'approved', 'admin_note' => $data['note'] ?? null]);

                return ['seller' => $locked, 'status' => $data['action'] === 'suspend' ? 'suspended' : 'reinstated'];
            }

            // Two admins clicking at once: only the first decision counts.
            if (! in_array($locked->status, ['in_review', 'info_requested'], true)) {
                return ['error' => 'This application was already decided (' . str_replace('_', ' ', $locked->status) . ').'];
            }
            if ($data['action'] === 'approve' && ($blockers = self::blockers($locked))) {
                return ['error' => 'Cannot approve yet: ' . implode('; ', $blockers) . '.'];
            }

            $status = ['approve' => 'approved', 'request_info' => 'info_requested', 'reject' => 'rejected'][$data['action']];
            $locked->update([
                'status' => $status,
                'admin_note' => $data['note'] ?? null,
                'approved_at' => $status === 'approved' ? now() : null,
            ]);

            return ['seller' => $locked, 'status' => $status];
        });

        if (isset($result['error'])) {
            return back()->with('error', $result['error']);
        }

        $this->notify($result['seller'], $result['status'], $data['note'] ?? null);
        \App\Models\AdminAction::log('seller.' . $data['action'], $result['seller'], $result['seller']->store_name . ' → ' . $result['status'] . (! empty($data['note']) ? ': ' . $data['note'] : ''));

        return redirect()->route('admin.sellers.index')->with('success', $result['seller']->store_name . ': ' . str_replace('_', ' ', $result['status']) . '. The seller was emailed.');
    }

    /** Streams a private document to the signed-in admin; never a public URL. */
    public function document(Seller $seller, string $type)
    {
        abort_unless(in_array($type, self::DOCUMENTS, true), 404);
        $doc = $seller->documents()->where('type', $type)->firstOrFail();
        abort_unless(Storage::disk('local')->exists($doc->path), 404);

        \App\Models\AdminAction::log('seller.document_view', $seller, ($seller->store_name ?: $seller->owner_name) . ": opened {$type}");

        return Storage::disk('local')->response($doc->path, null, [
            'Content-Disposition' => 'inline',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** Hard stops: approving without these would let an unverified store go live. */
    public static function blockers(Seller $seller): array
    {
        $out = [];
        if ($seller->documents->pluck('type')->intersect(self::DOCUMENTS)->count() < count(self::DOCUMENTS)) {
            $out[] = 'a required document is missing';
        }
        if (! $seller->stripe_account_id) {
            $out[] = 'no bank account is connected';
        } elseif (! $seller->stripe_payouts_enabled) {
            $out[] = 'Stripe has not verified the business and bank yet';
        }

        return $out;
    }

    /** @return list<array{0:string,1:string,2?:list<string>}> [state ok|warn|fail, text, what is still missing] */
    public static function checks(Seller $seller): array
    {
        $domain = strtolower(substr(strrchr((string) $seller->owner_email, '@') ?: '', 1));
        $dupe = $seller->ein ? Seller::where('ein', $seller->ein)->where('id', '!=', $seller->id)->exists() : false;

        return [
            [preg_match('/^\d{2}-\d{7}$/', (string) $seller->ein) && $seller->ein !== '00-0000000' ? 'ok' : 'fail', 'EIN format is valid'],
            [$dupe ? 'fail' : 'ok', $dupe ? 'Another seller already uses this EIN' : 'EIN is not used by another seller'],
            [in_array($domain, self::WEBMAIL, true) ? 'warn' : 'ok', in_array($domain, self::WEBMAIL, true) ? 'Owner email is a free webmail address' : 'Owner email is on a business domain'],
            [$seller->documents->count() >= count(self::DOCUMENTS) ? 'ok' : 'fail', 'All five documents uploaded'],
            [$seller->stripe_account_id ? 'ok' : 'fail', 'Bank connected through Stripe'],
            [$seller->stripe_payouts_enabled ? 'ok' : 'fail', 'Stripe business verification: ' . ($seller->stripe_payouts_enabled ? 'payouts enabled' : 'not complete'), \App\Services\SellerVerification::readable($seller->stripe_requirements)],
            [$seller->identity_status === 'verified' ? 'ok' : 'warn', 'Owner ID and selfie (Stripe Identity, optional): ' . str_replace('_', ' ', $seller->identity_status ?: 'not started')],
        ];
    }

    protected function notify(Seller $seller, string $status, ?string $note): void
    {
        [$subject, $headline, $body, $btn] = match ($status) {
            'approved' => ['Your Peyton Ghalib store is approved', 'You\'re approved!', 'Your seller account is verified. Your store goes live as soon as your products are approved too.', ['Open Seller Center', route('seller.dashboard')]],
            'suspended' => ['Your Peyton Ghalib store is suspended', 'Your store is suspended', 'Your store and listings are hidden from shoppers and payouts are on hold. Please still ship any open orders. Reply to this email if you have questions.', ['Open Seller Center', route('seller.dashboard')]],
            'reinstated' => ['Your Peyton Ghalib store is back', 'Your store is live again', 'Your store and listings are back on sale, and held payouts are released on the next payout run.', ['Open Seller Center', route('seller.dashboard')]],
            'info_requested' => ['More information needed for your seller application', 'We need a bit more from you', 'Please update your details and resubmit. We will review again right away.', ['Update my application', route('seller.dashboard')]],
            default => ['Your Peyton Ghalib seller application', 'We couldn\'t approve your application', 'After review, we are unable to approve your seller application.', [null, null]],
        };

        try {
            Mail::to($seller->user->email)->send(new SellerNoticeMail($subject, $headline, $body, $note, $btn[0], $btn[1]));
        } catch (\Throwable $e) {
            Log::warning("Seller decision email to {$seller->id} failed: " . $e->getMessage());
        }
    }
}
