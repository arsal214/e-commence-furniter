<?php

namespace App\Services;

use App\Mail\OrderShippedMail;
use App\Models\Order;
use App\Models\Seller;
use App\Models\Shipment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/** The life of one seller's parcel in an order: created when paid, shipped, delivered, then earning. */
class ShipmentService
{
    /**
     * One shipment per seller in a paid order, with what the seller earns after commission.
     * Safe to call twice: a seller's shipment for an order is created once.
     */
    public function createForOrder(Order $order): void
    {
        $order->loadMissing('items');
        $lines = $order->items->whereNotNull('seller_id')->groupBy('seller_id');
        $promoted = Seller::whereIn('id', $lines->keys())->where('ads_active', true)->pluck('id');
        \App\Support\StoreSettings::apply(); // the admin's commission rate, also when this runs outside a web request

        foreach ($lines as $sellerId => $items) {
            // What the buyer paid for these items, plus the shipping this seller charged for them.
            $gross = round((float) $items->sum('total') - (float) $items->sum('coupon_discount') + (float) $items->sum('shipping'), 2);
            $percent = config('marketplace.commission_percent') + ($promoted->contains($sellerId) ? config('marketplace.promoted_percent') : 0);
            $fee = round($gross * $percent / 100, 2);

            Shipment::firstOrCreate(['order_id' => $order->id, 'seller_id' => $sellerId], ['status' => 'pending', 'gross' => $gross, 'fee' => $fee, 'net' => round($gross - $fee, 2)]);
        }
    }

    public function markShipped(Shipment $shipment, string $carrier, string $tracking): bool
    {
        return DB::transaction(function () use ($shipment, $carrier, $tracking) {
            $s = Shipment::whereKey($shipment->id)->lockForUpdate()->first();
            if ($s->status !== 'pending') {
                return false;
            }
            $s->update(['status' => 'shipped', 'carrier' => $carrier, 'tracking_number' => $tracking, 'shipped_at' => now(),
                'auto_deliver_at' => now()->addDays(config('marketplace.auto_deliver_days'))]);

            $this->refreshOrder($s->order);
            $this->emailBuyer($s->fresh());

            return true;
        });
    }

    /** Idempotent: lifetime sales are added once, by the call that flips the status. */
    public function markDelivered(Shipment $shipment): bool
    {
        return DB::transaction(function () use ($shipment) {
            $s = Shipment::whereKey($shipment->id)->lockForUpdate()->first();
            if ($s->status !== 'shipped') {
                return false;
            }
            $seller = Seller::whereKey($s->seller_id)->lockForUpdate()->first();

            $s->update(['status' => 'delivered', 'delivered_at' => now()]);

            $sales = round((float) $seller->delivered_sales + (float) $s->gross, 2);
            $seller->update(['delivered_sales' => $sales, 'level' => Seller::levelFor($sales)]);

            // The hold is the level the seller has when the parcel arrives: it never gets longer afterwards.
            $s->update(['release_at' => now()->addDays($seller->fresh()->holdDays())]);

            $this->refreshOrder($s->order);
            app(RewardsService::class)->earnForDelivery($s->fresh());

            return true;
        });
    }

    /** Parcels the carrier would have delivered by now, left alone while the buyer has an open claim. */
    public function autoDeliverDue(): int
    {
        $n = 0;
        Shipment::where('status', 'shipped')->where('auto_deliver_at', '<=', now())->each(function (Shipment $s) use (&$n) {
            if (! $s->openDispute() && $this->markDelivered($s)) {
                $n++;
            }
        });

        return $n;
    }

    /** The order is shipped / delivered once every seller parcel is (house items are handled by staff). */
    protected function refreshOrder(Order $order): void
    {
        $order->refresh();
        if ($order->items()->whereNull('seller_id')->exists() || in_array($order->status, ['cancelled'], true)) {
            return;
        }
        $statuses = Shipment::where('order_id', $order->id)->where('status', '!=', 'refunded')->pluck('status');
        if ($statuses->isEmpty()) {
            return;
        }
        if ($statuses->every(fn ($s) => $s === 'delivered')) {
            $order->update(['status' => 'delivered']);
        } elseif ($statuses->every(fn ($s) => in_array($s, ['shipped', 'delivered'], true))) {
            $order->update(['status' => 'shipped', 'shipped_at' => $order->shipped_at ?? now()]);
        }
    }

    protected function emailBuyer(Shipment $s): void
    {
        $order = $s->order;
        $order->forceFill(['carrier' => $s->carrier, 'supplier_tracking' => $s->tracking_number])->save();
        try {
            Mail::to($order->email)->send(new OrderShippedMail($order));
        } catch (\Throwable $e) {
            Log::warning("Shipped email for order {$order->id} failed: " . $e->getMessage());
        }
    }
}
