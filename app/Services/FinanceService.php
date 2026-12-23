<?php

namespace App\Services;

use App\Models\GiftCard;
use App\Models\Payout;
use App\Models\Seller;
use App\Models\Shipment;
use App\Support\SellerViews;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/** The platform's money: what sellers are owed, what is ours, and moving our share to our bank. */
class FinanceService
{
    public function __construct(protected StripeTransfers $stripe) {}

    /** Paid-for parcels that are not on a payout yet. */
    protected function unpaid()
    {
        return Shipment::where('status', '!=', 'refunded')->whereNull('payout_id')->whereHas('order', fn ($o) => $o->where('payment_status', 'paid'));
    }

    /**
     * What must stay in the Stripe balance: every unpaid seller share, transfers not confirmed yet,
     * unspent gift cards, and our commission on orders that can still be refunded (not past the hold).
     */
    public function reserve(): float
    {
        $refundable = $this->unpaid()->where(fn ($q) => $q->where('status', '!=', 'delivered')->orWhere('release_at', '>', now()));

        return round((float) $this->unpaid()->sum('net') + (float) $refundable->sum('fee')
            + (float) Payout::where('status', 'scheduled')->sum('amount')
            + (float) GiftCard::where('status', 'active')->sum('balance'), 2);
    }

    /** One seller's money, split by where it is. */
    public function sellerTotals(Seller $seller): array
    {
        [$holding, $ready] = SellerViews::unpaid($seller);
        $coming = $this->unpaid()->where('seller_id', $seller->id)->whereIn('status', ['pending', 'shipped'])->sum('net');
        $sold = Shipment::where('seller_id', $seller->id)->where('status', '!=', 'refunded')->whereHas('order', fn ($o) => $o->where('payment_status', 'paid'));

        return [
            'coming' => (float) $coming, 'hold' => (float) $holding->sum('net'), 'ready' => (float) $ready->sum('net'),
            'paid' => (float) Payout::where('seller_id', $seller->id)->where('status', 'paid')->sum('amount'),
            'sales' => (float) (clone $sold)->sum('gross'), 'commission' => (float) (clone $sold)->sum('fee'),
        ];
    }

    /**
     * Every store that has ever sold something.
     * shortcut: a few queries per store; group them in SQL once there are hundreds of stores.
     */
    public function sellers(): Collection
    {
        return Seller::whereIn('id', Shipment::select('seller_id'))->orderBy('store_name')->get()
            ->map(fn (Seller $s) => ['seller' => $s] + $this->sellerTotals($s));
    }

    /** @return array{available: float, pending: float}|null null when Stripe cannot be reached */
    public function balance(): ?array
    {
        try {
            return $this->stripe->balance();
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    public function safeToWithdraw(array $balance): float
    {
        return max(0, round($balance['available'] - $this->reserve(), 2));
    }

    /**
     * Sends our own share from the Stripe balance to our bank. Never more than what is free of the reserve.
     * The amount is worked out here, under a lock, so two clicks cannot take it twice.
     *
     * @return float what was sent (0 when there is nothing free)
     */
    public function withdrawCommission(): float
    {
        return Cache::lock('commission-withdraw', 60)->block(10, function () {
            $amount = $this->safeToWithdraw($this->stripe->balance());
            if ($amount < 1) {
                return 0.0;
            }
            $this->stripe->withdraw($amount, 'commission-' . Str::uuid());

            return $amount;
        });
    }
}
