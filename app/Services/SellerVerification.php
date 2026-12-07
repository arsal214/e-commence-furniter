<?php

namespace App\Services;

use App\Mail\SellerNoticeMail;
use App\Models\Seller;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Stripe\StripeClient;

/**
 * Who Stripe has verified. The business and bank are checked by Connect Express onboarding
 * (account.updated); the owner's photo ID and selfie by Stripe Identity.
 */
class SellerVerification
{
    protected function stripe(): StripeClient
    {
        return new StripeClient(config('services.stripe.secret'));
    }

    /** @return bool true when the event was a verification event */
    public function handle(object $event): bool
    {
        $obj = $event->data->object;

        if ($event->type === 'account.updated') {
            // Events can arrive out of order, so read the account as it is now rather than trusting the snapshot.
            if ($seller = Seller::where('stripe_account_id', $obj->id)->first()) {
                $this->syncAccount($seller, $this->stripe()->accounts->retrieve($obj->id));
            }

            return true;
        }

        if ($event->type === 'payout.failed') {
            if (! empty($event->account) && ($seller = Seller::where('stripe_account_id', $event->account)->first())) {
                $this->tell($seller, 'Your bank payout failed', 'Your bank rejected a payout. Open Seller Center > Payouts and update your bank account.', $obj->failure_message ?? null);
            }

            return true;
        }

        if (str_starts_with($event->type, 'identity.verification_session.')) {
            if ($seller = Seller::where('identity_session_id', $obj->id)->first()) {
                $this->syncIdentity($seller, $this->stripe()->identity->verificationSessions->retrieve($obj->id));
            }

            return true;
        }

        return false;
    }

    /** Stripe's requirement codes (individual.address.city, ...) as a short list a person can read. @return list<string> */
    public static function readable(?string $codes): array
    {
        $out = [];
        // A disabled_reason may lead the stored string ("requirements.past_due. a, b").
        foreach (preg_split('/\.?(?:,|\s|$)\s*/', (string) $codes, -1, PREG_SPLIT_NO_EMPTY) as $code) {
            $company = str_starts_with($code, 'company.');
            $out[] = match (true) {
                $code === 'requirements.past_due' => 'Overdue: Stripe has paused this account until these are sent',
                $code === 'requirements.pending_verification', $code === 'under_review' => 'Stripe is still reviewing this account',
                str_starts_with($code, 'rejected.') => 'Stripe rejected this account (' . str_replace('_', ' ', substr($code, 9)) . ')',
                str_starts_with($code, 'interv_') => 'Extra question from Stripe: ' . str_replace(['_', '.'], ' ', substr(strstr($code, '.') ?: '.details', 1)),
                str_contains($code, '.address') => $company ? 'Business address' : 'Home address',
                str_contains($code, 'verification.additional_document') => 'Second ID document',
                str_contains($code, 'verification.document') => $company ? 'Business verification document' : 'Photo of ID document',
                str_ends_with($code, 'id_number'), str_ends_with($code, 'ssn_last_4') => 'Social Security number (SSN)',
                str_ends_with($code, 'tax_id') => 'Business tax ID (EIN)',
                str_contains($code, '.dob.') => 'Date of birth',
                str_ends_with($code, '_name') => 'Legal name',
                str_starts_with($code, 'tos_acceptance') => 'Acceptance of Stripe terms',
                $code === 'external_account' => 'Bank account',
                $code === 'business_profile.mcc' => 'Business category',
                str_starts_with($code, 'business_profile.') => 'Business website or description',
                default => ucfirst(str_replace(['_', '.'], ' ', preg_replace('/^(individual|company|requirements)\./', '', $code))),
            };
        }

        return array_values(array_unique($out));
    }

    public function syncAccount(Seller $seller, object $account): void
    {
        $due = array_unique(array_merge($this->list($account->requirements->currently_due ?? []), $this->list($account->requirements->past_due ?? [])));
        $why = $account->requirements->disabled_reason ?? null;
        $was = $seller->stripe_payouts_enabled;
        \Illuminate\Support\Facades\Cache::forget(SellerBilling::last4Key($seller));

        $seller->update([
            'stripe_payouts_enabled' => (bool) $account->payouts_enabled,
            'stripe_requirements' => trim(($why ? "{$why}. " : '') . implode(', ', $due)) ?: null,
        ]);

        if ($was && ! $account->payouts_enabled) {
            $this->tell($seller, 'Payouts paused: Stripe needs more information', 'Stripe paused payouts to your bank. Open Seller Center > Payouts and complete what Stripe asks for.', $why);
        }
    }

    public function syncIdentity(Seller $seller, object $session): void
    {
        $seller->update([
            'identity_status' => $session->status,
            'identity_error' => mb_substr((string) ($session->last_error->reason ?? ''), 0, 250) ?: null,
        ]);
    }

    /** Pulls the latest from Stripe, for pages where a webhook may not have arrived. A Stripe outage keeps the stored state. */
    public function refresh(Seller $seller): void
    {
        try {
            if ($seller->stripe_account_id) {
                $this->syncAccount($seller, $this->stripe()->accounts->retrieve($seller->stripe_account_id));
            }
            if ($seller->identity_session_id && $seller->identity_status !== 'verified') {
                $this->syncIdentity($seller, $this->stripe()->identity->verificationSessions->retrieve($seller->identity_session_id));
            }
        } catch (\Throwable $e) {
            Log::warning("Verification refresh for seller {$seller->id} failed: " . $e->getMessage());
        }
    }

    /** Stripe's hosted ID check; null when there is nothing for the seller to do (verified or processing). */
    public function identityUrl(Seller $seller): ?string
    {
        $sessions = $this->stripe()->identity->verificationSessions;

        // Reuse an unfinished session: each new one is a separate billed verification.
        $session = $seller->identity_session_id ? $sessions->retrieve($seller->identity_session_id) : null;
        if (! $session || $session->status === 'canceled') {
            $session = $sessions->create([
                'type' => 'document',
                'options' => ['document' => ['require_matching_selfie' => true, 'require_live_capture' => true]],
                'metadata' => ['seller_id' => $seller->id],
                'return_url' => route('seller.identity.return'),
            ]);
            $seller->update(['identity_session_id' => $session->id]);
        }
        $this->syncIdentity($seller, $session);

        return $session->status === 'requires_input' ? $session->url : null;
    }

    /** Stripe lists arrive as arrays; tolerate a missing one. @return list<string> */
    protected function list(mixed $value): array
    {
        return is_array($value) ? $value : [];
    }

    protected function tell(Seller $seller, string $subject, string $body, ?string $note): void
    {
        try {
            Mail::to($seller->user->email)->send(new SellerNoticeMail($subject, $subject, $body, $note));
        } catch (\Throwable $e) {
            Log::warning("Verification email to seller {$seller->id} failed: " . $e->getMessage());
        }
    }
}
