<?php

namespace App\Services;

use App\Models\Seller;
use Illuminate\Support\Facades\Cache;
use Stripe\Account;
use Stripe\AccountLink;
use Stripe\StripeClient;

/**
 * Everything the seller's bank setup needs from Stripe. Bank and ID details are entered on Stripe's own
 * pages (Connect embedded components), so our servers never see a bank account number.
 */
class SellerBilling
{
    protected function stripe(): StripeClient
    {
        return new StripeClient(config('services.stripe.secret'));
    }

    /**
     * The seller's Stripe account, created when missing. We collect requirements (so no Stripe login popup and
     * the bank can be attached by API), which also makes the platform liable for negative balances.
     * An unfinished account of the old Express kind is replaced; a finished one is kept.
     */
    protected function ensureAccount(Seller $seller): Account
    {
        $stripe = $this->stripe();
        if ($seller->stripe_account_id) {
            $account = $stripe->accounts->retrieve($seller->stripe_account_id);
            if ($this->platformCollects($account) || $account->details_submitted) {
                return $account;
            }
        }

        $account = $stripe->accounts->create([
            'controller' => [
                'requirement_collection' => 'application',
                'stripe_dashboard' => ['type' => 'none'],
                'fees' => ['payer' => 'application'],
                'losses' => ['payments' => 'application'],
            ],
            'country' => 'US',
            'email' => $seller->user->email,
            'capabilities' => ['card_payments' => ['requested' => true], 'transfers' => ['requested' => true]],
            'metadata' => ['seller_id' => $seller->id],
        ]);
        $seller->update(['stripe_account_id' => $account->id]);

        return $account;
    }

    private function platformCollects(Account $account): bool
    {
        return ($account->controller->requirement_collection ?? null) === 'application';
    }

    /** Client secret for Stripe's bank picker (search Chase, Bank of America, ...) that links the seller's own bank. */
    public function bankPickerSecret(Seller $seller): string
    {
        $this->ensureAccount($seller);

        return $this->stripe()->financialConnections->sessions->create([
            'account_holder' => ['type' => 'account', 'account' => $seller->stripe_account_id],
            'permissions' => ['payment_method'],
            'filters' => ['countries' => ['US']],
        ])->client_secret;
    }

    /** Makes the bank the seller picked their payout account. $token is the btok_ id Stripe.js returned. */
    public function attachBank(Seller $seller, string $token): void
    {
        Cache::forget(self::last4Key($seller));
        try {
            $this->stripe()->accounts->createExternalAccount($seller->stripe_account_id, ['external_account' => $token, 'default_for_currency' => true]);
        } catch (\Stripe\Exception\PermissionException $e) {
            // Once Stripe's own form has opened for an Express account, only that form may change the bank.
            // The page continues to it, where the seller adds or checks the bank.
            if ($e->getStripeCode() !== 'oauth_not_supported') {
                throw $e;
            }
            \Illuminate\Support\Facades\Log::info("Seller {$seller->id}: bank must be added in Stripe's form.");
        }
    }

    /** Client secret that mounts Stripe's embedded onboarding (US bank and identity) on our own page. */
    public function bankSecret(Seller $seller): string
    {
        $onboarding = ['enabled' => true];
        if ($this->platformCollects($this->ensureAccount($seller))) {
            $onboarding['features'] = ['disable_stripe_user_authentication' => true, 'external_account_collection' => true];
        }

        return $this->stripe()->accountSessions->create([
            'account' => $seller->stripe_account_id,
            'components' => ['account_onboarding' => $onboarding],
        ])->client_secret;
    }

    /**
     * Client secret for changing the bank on our own page, or null for an old Express account.
     * Stripe's login is off: MoneyController asks for an email code (and the authenticator code when on) first.
     */
    public function manageSecret(Seller $seller): ?string
    {
        if (! $this->platformCollects($this->stripe()->accounts->retrieve($seller->stripe_account_id))) {
            return null;
        }

        return $this->stripe()->accountSessions->create([
            'account' => $seller->stripe_account_id,
            'components' => ['account_management' => ['enabled' => true, 'features' => ['disable_stripe_user_authentication' => true, 'external_account_collection' => true]]],
        ])->client_secret;
    }

    /** What the seller added on Stripe, for the admin to see. We never store account numbers; Stripe keeps the full number. */
    public function bankSummary(Seller $seller): string
    {
        $a = $this->stripe()->accounts->retrieve($seller->stripe_account_id, ['expand' => ['external_accounts']]);
        $bank = $a->external_accounts->data[0] ?? null;
        if (! $bank) {
            return 'Stripe account created, but no bank added yet';
        }

        return trim(($bank->bank_name ?: 'Bank') . ' · account ending ' . $bank->last4 . ' · routing ' . $bank->routing_number
            . ' · ' . $bank->status . ($a->payouts_enabled ? ' · payouts enabled' : ' · payouts not enabled yet')
            . ($a->requirements->currently_due ? ' · Stripe still needs: ' . implode(', ', SellerVerification::readable(implode(', ', $a->requirements->currently_due))) : ''));
    }

    /**
     * Last 4 digits of the payout bank: '' when none is added, null when Stripe cannot be reached.
     * shortcut: cached lookup per seller; store it on the seller row if the admin payout list gets slow.
     */
    public function bankLast4(Seller $seller): ?string
    {
        if (! $seller->stripe_account_id) {
            return '';
        }

        try {
            return Cache::remember(self::last4Key($seller), now()->addHour(), function () use ($seller) {
                $banks = collect($this->stripe()->accounts->retrieve($seller->stripe_account_id, ['expand' => ['external_accounts']])->external_accounts->data ?? []);

                return (string) (($banks->first(fn ($b) => $b->default_for_currency ?? false) ?? $banks->first())->last4 ?? '');
            });
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    public static function last4Key(Seller $seller): string
    {
        return "bank-last4:{$seller->stripe_account_id}";
    }

    /** Old accounts only: Stripe's Express dashboard, where the seller manages the bank account. */
    public function bankLoginUrl(Seller $seller): string
    {
        return $this->stripe()->accounts->createLoginLink($seller->stripe_account_id)->url;
    }

    public function bankReady(Seller $seller): bool
    {
        if (! $seller->stripe_account_id) {
            return false;
        }
        Cache::forget(self::last4Key($seller));

        return (bool) $this->stripe()->accounts->retrieve($seller->stripe_account_id)->details_submitted;
    }
}
