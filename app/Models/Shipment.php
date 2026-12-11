<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Shipment extends Model
{
    /** The carrier's public tracking page for this parcel, or null for "Other" carriers. */
    public function trackingUrl(): ?string
    {
        $n = rawurlencode(str_replace(' ', '', (string) $this->tracking_number));
        if ($n === '') {
            return null;
        }

        return match (strtoupper((string) $this->carrier)) {
            'USPS' => "https://tools.usps.com/go/TrackConfirmAction?tLabels={$n}",
            'UPS' => "https://www.ups.com/track?tracknum={$n}",
            'FEDEX' => "https://www.fedex.com/fedextrack/?trknbr={$n}",
            'DHL' => "https://www.dhl.com/us-en/home/tracking/tracking-express.html?tracking-id={$n}",
            default => null,
        };
    }

    protected $fillable = ['order_id', 'seller_id', 'status', 'carrier', 'tracking_number', 'shipped_at', 'auto_deliver_at', 'delivered_at', 'received_at', 'gross', 'fee', 'net', 'release_at', 'payout_id', 'label_url', 'label_cost', 'refunded_amount'];

    protected $casts = [
        'shipped_at' => 'datetime', 'auto_deliver_at' => 'datetime', 'delivered_at' => 'datetime', 'received_at' => 'datetime', 'release_at' => 'datetime',
        'gross' => 'decimal:2', 'label_cost' => 'decimal:2', 'refunded_amount' => 'decimal:2', 'fee' => 'decimal:2', 'net' => 'decimal:2',
    ];

    public function order()  { return $this->belongsTo(Order::class); }
    public function seller() { return $this->belongsTo(Seller::class); }
    public function payout() { return $this->belongsTo(Payout::class); }

    /** The order lines this parcel is made of. */
    public function lines()
    {
        return OrderItem::where('order_id', $this->order_id)->where('seller_id', $this->seller_id);
    }

    /** Hours the buyer has after delivery to confirm it arrived or report a problem; after that no refund claim. */
    public const CONFIRM_HOURS = 48;

    /** When the buyer's window to report a problem closes, or null while it is not running. */
    public function confirmBy(): ?\Illuminate\Support\Carbon
    {
        return $this->status === 'delivered' && $this->delivered_at && ! $this->received_at ? $this->delivered_at->copy()->addHours(self::CONFIRM_HOURS) : null;
    }

    /** Delivered and the buyer confirmed it, or let the 48 hours pass: claims are closed. */
    public function claimWindowClosed(): bool
    {
        return $this->status === 'delivered' && $this->delivered_at && ($this->received_at || $this->confirmBy()->isPast());
    }

    public function openDispute(): ?Dispute
    {
        return Dispute::where('order_id', $this->order_id)->where('seller_id', $this->seller_id)->where('status', 'open')->first();
    }
}
