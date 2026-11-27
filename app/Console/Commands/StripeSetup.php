<?php

namespace App\Console\Commands;

use App\Services\SellerBilling;
use Illuminate\Console\Command;
use Stripe\StripeClient;
use Stripe\Util\ApiVersion;

/** Creates what the marketplace needs on the Stripe account. Safe to run again: it reuses what exists. */
class StripeSetup extends Command
{
    protected $signature = 'stripe:setup {--url= : Public https address of the site; also creates the two webhook endpoints}';

    protected $description = 'Create the seller plan, billing portal and webhook endpoints in Stripe';

    public const PLATFORM_EVENTS = [
        'payment_intent.succeeded', 'checkout.session.completed', 'checkout.session.async_payment_succeeded',
        'customer.subscription.updated', 'customer.subscription.deleted', 'invoice.paid', 'invoice.payment_failed',
        'charge.refunded', 'charge.dispute.created', 'charge.dispute.updated', 'charge.dispute.closed',
        'radar.early_fraud_warning.created', 'review.opened', 'review.closed',
        'identity.verification_session.verified', 'identity.verification_session.requires_input',
        'identity.verification_session.processing', 'identity.verification_session.canceled',
    ];

    public const CONNECT_EVENTS = ['account.updated', 'payout.failed'];

    public function handle(SellerBilling $billing): int
    {
        $secret = (string) config('services.stripe.secret');
        if (! $secret) {
            $this->error('STRIPE_SECRET is not set.');

            return self::FAILURE;
        }
        $url = rtrim((string) $this->option('url'), '/');
        if ($url && ! str_starts_with($url, 'https://')) {
            $this->error('--url must start with https://');

            return self::FAILURE;
        }
        $stripe = new StripeClient($secret);
        $this->info('Stripe mode: ' . (str_contains($secret, '_live_') ? 'LIVE' : 'test'));

        $this->line('Seller plan price: ' . (config('services.stripe.seller_price_id') ?: $billing->planPriceId($stripe)));
        $this->line('Billing portal: ' . $this->portal($stripe));

        if ($url) {
            $this->webhook($stripe, "{$url}/stripe/webhook", false, self::PLATFORM_EVENTS, 'STRIPE_WEBHOOK_SECRET');
            $this->webhook($stripe, "{$url}/stripe/webhook", true, self::CONNECT_EVENTS, 'STRIPE_CONNECT_WEBHOOK_SECRET');
        } else {
            $this->warn('Webhooks skipped. Run again with --url=https://your-domain on the live site.');
        }

        return self::SUCCESS;
    }

    protected function portal(StripeClient $stripe): string
    {
        if ($existing = $stripe->billingPortal->configurations->all(['active' => true, 'limit' => 1])->data) {
            return $existing[0]->id . ' (already set up)';
        }

        return $stripe->billingPortal->configurations->create(['features' => [
            'payment_method_update' => ['enabled' => true],
            'invoice_history' => ['enabled' => true],
            'subscription_cancel' => ['enabled' => true, 'mode' => 'at_period_end'],
        ]])->id . ' (created)';
    }

    protected function webhook(StripeClient $stripe, string $url, bool $connect, array $events, string $envName): void
    {
        $scope = $connect ? 'connect' : 'platform';
        $here = collect($stripe->webhookEndpoints->all(['limit' => 100])->data)->where('url', $url);

        if ($mine = $here->first(fn ($e) => ($e->metadata['scope'] ?? null) === $scope)) {
            $stripe->webhookEndpoints->update($mine->id, ['enabled_events' => $events]);
            $this->line("Webhook ({$scope}): {$mine->id} updated. Its secret is in the Stripe dashboard.");

            return;
        }
        // An endpoint made by hand has no tag; adding another would deliver every event twice.
        if ($here->contains(fn ($e) => empty($e->metadata['scope']))) {
            $this->warn("Webhook ({$scope}): an endpoint for {$url} was made by hand. Delete it in Stripe and run this again.");

            return;
        }

        $endpoint = $stripe->webhookEndpoints->create([
            'url' => $url, 'enabled_events' => $events, 'connect' => $connect,
            'api_version' => ApiVersion::CURRENT, 'metadata' => ['scope' => $scope],
        ]);
        $this->line("Webhook ({$scope}): {$endpoint->id} created. Add to .env:");
        $this->line("{$envName}={$endpoint->secret}");
    }
}
