<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A buyer's Best Offer on a listing, and the seller's answer. */
class Offer extends Model
{
    public const REPLY_HOURS = 48; // seller (or buyer, on a counter) must answer within this
    public const BUY_HOURS = 48;   // an accepted offer must be bought within this

    protected $fillable = ['product_id', 'seller_id', 'buyer_id', 'amount', 'qty', 'message', 'status', 'counter_amount', 'seller_note', 'expires_at', 'order_id', 'from_seller'];

    protected $casts = ['from_seller' => 'boolean', 'amount' => 'decimal:2', 'counter_amount' => 'decimal:2', 'expires_at' => 'datetime'];

    public function product() { return $this->belongsTo(Product::class); }
    public function seller()  { return $this->belongsTo(Seller::class); }
    public function buyer()   { return $this->belongsTo(User::class, 'buyer_id'); }

    /** Status with time applied: an offer past its deadline reads as expired without a cron job. */
    public function state(): string
    {
        return in_array($this->status, ['pending', 'countered', 'accepted'], true) && $this->expires_at?->isPast() ? 'expired' : $this->status;
    }

    /** What the buyer pays per unit once agreed: the counter if they took it, else their own amount. */
    public function agreedPrice(): float
    {
        return (float) ($this->counter_amount ?? $this->amount);
    }

    public function canBuy(?User $user): bool
    {
        return $user && $user->id === $this->buyer_id && $this->state() === 'accepted';
    }
}
