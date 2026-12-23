<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Payout;
use Stripe\StripeClient;

/** The only place that moves money out through Stripe: seller payouts and buyer refunds. */
class StripeTransfers
{
    protected function stripe(): StripeClient
    {
        return new StripeClient(config('services.stripe.secret'));
    }

    /** Sends a payout to the seller's connected account. The idempotency key makes a retry safe. */
    public function transfer(Payout $payout, string $account): string
    {
        $t = $this->stripe()->transfers->create([
            'amount' => (int) round((float) $payout->amount * 100), 'currency' => 'usd', 'destination' => $account,
            'transfer_group' => "payout-{$payout->id}",
            'description' => "Peyton Ghalib payout #{$payout->id}", 'metadata' => ['payout_id' => $payout->id, 'seller_id' => $payout->seller_id],
        ], ['idempotency_key' => "payout-{$payout->id}"]);

        return $t->id;
    }

    /** The transfer already made for a payout, if Stripe has one. */
    public function find(Payout $payout): ?string
    {
        return $this->stripe()->transfers->all(['transfer_group' => "payout-{$payout->id}", 'limit' => 1])->data[0]->id ?? null;
    }

    /** Our own Stripe balance in dollars. */
    public function balance(): array
    {
        $b = $this->stripe()->balance->retrieve();
        $usd = fn ($list) => collect($list)->where('currency', 'usd')->sum('amount') / 100;

        return ['available' => $usd($b->available), 'pending' => $usd($b->pending)];
    }

    /** Sends part of our balance to our own bank. */
    public function withdraw(float $amount, string $key): string
    {
        return $this->stripe()->payouts->create(['amount' => (int) round($amount * 100), 'currency' => 'usd', 'description' => 'Peyton Ghalib commission'], ['idempotency_key' => $key])->id;
    }

    /** The latest transfers to our own bank. */
    public function withdrawals(): array
    {
        return collect($this->stripe()->payouts->all(['limit' => 10])->data)
            ->map(fn ($p) => ['date' => date('M j, Y', $p->created), 'amount' => $p->amount / 100, 'status' => $p->status])->all();
    }

    /** Takes money back from a seller's connected account. */
    public function reverse(string $transferId, float $amount, string $key): string
    {
        return $this->stripe()->transfers->createReversal($transferId, ['amount' => (int) round($amount * 100)], ['idempotency_key' => $key])->id;
    }

    /** Refunds part of a card payment. Throws when the order was not paid by card through Stripe. */
    public function refund(Order $order, float $amount, string $key): string
    {
        if ($order->payment_method !== 'stripe' || ! $order->stripe_payment_intent) {
            throw new \RuntimeException('Only Stripe payments can be refunded here. Refund PayPal orders in PayPal.');
        }

        return $this->stripe()->refunds->create([
            'payment_intent' => $order->stripe_payment_intent, 'amount' => (int) round($amount * 100), 'metadata' => ['order_id' => $order->id],
        ], ['idempotency_key' => $key])->id;
    }
}
