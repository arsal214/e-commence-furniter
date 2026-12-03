<?php

namespace App\Services;

use App\Models\Seller;
use Stripe\Account;
use Stripe\AccountLink;
use Stripe\Customer;
use Stripe\Checkout\Session;
use Stripe\StripeClient;

/**
 * Everything the seller sign-up needs from Stripe. Card details and bank/ID details are
 * entered on Stripe's own pages (Checkout and Connect embedded components), so our servers never
 * see a card number or a bank account number.
 */
class SellerBilling
{
    protected function stripe(): StripeClient
    {
        return new StripeClient(config('services.stripe.secret'));
    }

    /** The $19.99/month plan's price id: found by lookup key on this Stripe account, created the first time it is missing. */
    public function planPriceId(StripeClient $stripe): string
    {
        $found = $stripe->prices->all(['lookup_keys' => ['seller_plan_monthly'], 'active' => true, 'limit' => 1])->data;
        if ($found) {
            return $found[0]->id;
        }

        return $stripe->prices->create([
            'unit_amount' => 1999, 'currency' => 'usd', 'recurring' => ['interval' => 'month'],
            'lookup_key' => 'seller_plan_monthly', 'transfer_lookup_key' => true,
            'product_data' => ['name' => 'Seller plan'],
        ])->id;
    }

    /** Client secret that mounts Stripe's embedded Checkout for the $19.99/month seller plan on our own page. */
    public function subscribeSecret(Seller $seller): string
    {
        $stripe = $this->stripe();
        $priceId = config('services.stripe.seller_price_id') ?: $this->planPriceId($stripe);
        if (! $seller->stripe_customer_id) {
            $customer = $stripe->customers->create(['email' => $seller->user->email, 'name' => $seller->user->name, 'metadata' => ['seller_id' => $seller->id]]);
            $seller->update(['stripe_customer_id' => $customer->id]);
        }

        $session = $stripe->checkout->sessions->create([
            'mode' => 'subscription',
            'customer' => $seller->stripe_customer_id,
            'client_reference_id' => (string) $seller->id,
            'line_items' => [['price' => $priceId, 'quantity' => 1]],
            'ui_mode' => 'embedded',
            'return_url' => route('seller.plan.return') . '?session_id={CHECKOUT_SESSION_ID}',
            'subscription_data' => ['metadata' => ['seller_id' => $seller->id]],
        ]);

        return $session->client_secret;
    }

    /** True when the Checkout session belongs to this seller and the subscription is paid. */
    public function confirmSubscription(Seller $seller, string $sessionId): bool
    {
        $session = $this->stripe()->checkout->sessions->retrieve($sessionId);

        if ((string) $session->client_reference_id !== (string) $seller->id || $session->payment_status !== 'paid') {
            return false;
        }

        $seller->update([
            'subscription_status' => 'active',
            'stripe_customer_id' => $session->customer,
            'stripe_subscription_id' => $session->subscription,
        ]);

        return true;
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
     * Stripe's own login stays on here, so a stolen site password cannot redirect payouts.
     */
    public function manageSecret(Seller $seller): ?string
    {
        if (! $this->platformCollects($this->stripe()->accounts->retrieve($seller->stripe_account_id))) {
            return null;
        }

        return $this->stripe()->accountSessions->create([
            'account' => $seller->stripe_account_id,
            'components' => ['account_management' => ['enabled' => true]],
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
            . ($a->requirements->currently_due ? ' · Stripe still needs: ' . implode(', ', $a->requirements->currently_due) : ''));
    }

    /** Takes dollars off the next invoice (a negative customer balance Stripe applies automatically). */
    public function credit(Seller $seller, int $dollars): void
    {
        $this->stripe()->customers->createBalanceTransaction($seller->stripe_customer_id, [
            'amount' => -$dollars * 100, 'currency' => 'usd', 'description' => 'Reward points redeemed',
        ]);
    }

    /** Takes an exact amount (in dollars) off the next invoice. */
    public function creditAmount(Seller $seller, float $dollars, string $description): void
    {
        $this->stripe()->customers->createBalanceTransaction($seller->stripe_customer_id, [
            'amount' => -(int) round($dollars * 100), 'currency' => 'usd', 'description' => $description,
        ]);
    }

    /** Adds a one-off charge (such as promoted-listing clicks) to the seller's next plan invoice. */
    public function addInvoiceItem(Seller $seller, float $dollars, string $description): void
    {
        $this->stripe()->invoiceItems->create(['customer' => $seller->stripe_customer_id, 'amount' => (int) round($dollars * 100), 'currency' => 'usd', 'description' => $description]);
    }

    /** Stripe's page for changing the card or cancelling the plan. Needs the Customer Portal switched on in Stripe. */
    public function portalUrl(Seller $seller): string
    {
        return $this->stripe()->billingPortal->sessions->create(['customer' => $seller->stripe_customer_id, 'return_url' => route('seller.billing')])->url;
    }

    /** Old accounts only: Stripe's Express dashboard, where the seller manages the bank account. */
    public function bankLoginUrl(Seller $seller): string
    {
        return $this->stripe()->accounts->createLoginLink($seller->stripe_account_id)->url;
    }

    /** @return list<array{d:string,v:string,s:string}> the plan's recent invoices, empty when Stripe is unreachable */
    public function invoices(Seller $seller): array
    {
        if (! $seller->stripe_customer_id) {
            return [];
        }

        try {
            return collect($this->stripe()->invoices->all(['customer' => $seller->stripe_customer_id, 'limit' => 12])->data)->map(fn ($i) => [
                'd' => date('M j, Y', $i->created), 'v' => '$' . number_format($i->amount_paid / 100, 2), 's' => ucfirst((string) $i->status),
            ])->all();
        } catch (\Throwable $e) {
            return [];
        }
    }

    public function bankReady(Seller $seller): bool
    {
        if (! $seller->stripe_account_id) {
            return false;
        }

        return (bool) $this->stripe()->accounts->retrieve($seller->stripe_account_id)->details_submitted;
    }
}
