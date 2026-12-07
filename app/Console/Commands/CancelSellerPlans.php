<?php

namespace App\Console\Commands;

use App\Models\Seller;
use Illuminate\Console\Command;
use Stripe\StripeClient;

/** One-off after the move to commission: stops Stripe charging sellers the old monthly plan. Safe to run again. */
class CancelSellerPlans extends Command
{
    protected $signature = 'seller:cancel-plans {--force : Cancel without asking}';

    protected $description = 'Cancel every old monthly seller subscription in Stripe';

    public function handle(): int
    {
        $secret = (string) config('services.stripe.secret');
        if (! $secret) {
            $this->error('STRIPE_SECRET is not set.');

            return self::FAILURE;
        }
        $mode = str_contains($secret, '_live_') ? 'LIVE' : 'test';
        if (! $this->option('force') && ! $this->confirm("Cancel all seller subscriptions in Stripe {$mode} mode?")) {
            return self::SUCCESS;
        }

        $stripe = app()->bound(StripeClient::class) ? app(StripeClient::class) : new StripeClient($secret);
        $failed = $cancelled = 0;
        // Ask Stripe per customer: our column holds one id, and a seller may have paid twice or missed a webhook.
        foreach (Seller::whereNotNull('stripe_customer_id')->get() as $seller) {
            try {
                foreach ($stripe->subscriptions->all(['customer' => $seller->stripe_customer_id, 'limit' => 100])->data as $sub) {
                    $stripe->subscriptions->cancel($sub->id);
                    $cancelled++;
                    $this->line("Seller {$seller->id}: cancelled {$sub->id}.");
                }
                $seller->update(['subscription_status' => 'cancelled']);
            } catch (\Throwable $e) {
                $failed++;
                $this->error("Seller {$seller->id}: " . $e->getMessage());
            }
        }
        $this->info("{$cancelled} subscription(s) cancelled, {$failed} seller(s) failed.");

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
