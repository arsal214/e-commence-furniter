<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Order extends Model
{
    protected static function booted(): void
    {
        // Tell the buyer's phone when their order moves. "shipped" is pushed by ShipmentService with the tracking number.
        static::updated(function (Order $o) {
            if (! $o->user_id) {
                return;
            }
            $say = null;
            if ($o->wasChanged('payment_status') && $o->payment_status === 'paid') {
                $say = ['Payment received', 'Thanks! We are getting your order ready.'];
            } elseif ($o->wasChanged('status')) {
                $say = match ($o->status) {
                    'processing' => ['Order confirmed', 'The seller is preparing your order.'],
                    'out_for_delivery' => ['Out for delivery', 'Your order is on its way to you today.'],
                    'delivered' => ['Order delivered', 'Your order has been delivered. Enjoy!'],
                    'cancelled', 'canceled' => ['Order cancelled', 'Your order was cancelled.'],
                    'refunded' => ['Order refunded', 'Your refund is on its way.'],
                    default => null,
                };
            }
            $say && app(\App\Services\PushService::class)->send($o->user_id, $say[0], "{$say[1]} Order {$o->tracking_number}", ['screen' => 'order', 'order' => $o->tracking_number, 'mode' => 'buyer']);
        });
    }

    protected $fillable = [
        'user_id', 'name', 'email', 'phone', 'city', 'state', 'zip', 'country',
        'address', 'address2', 'notes', 'payment_method', 'is_gift', 'gift_message', 'registry_id',
        'payment_status', 'stripe_payment_intent', 'stripe_livemode',
        'paypal_order_id', 'paypal_livemode', 'shipping',
        'subtotal', 'shipping_cost', 'discount', 'welcome_claim_id', 'total', 'status',
        'confirmation_sent_at', 'purchase_tracked_at',
        'utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term',
        'meta_fbp', 'meta_fbc', 'client_ip', 'client_user_agent', 'meta_event_sent_at',
        'tracking_number', 'supplier_name', 'supplier_order_id',
        'supplier_tracking', 'carrier', 'shipped_at',
        'coupon_code', 'coupon_discount', 'points_used', 'points_discount', 'gift_card_discount', 'payment_token', 'payment_requested_at', 'payment_request_count', 'stock_issue',
    ];

    protected $casts = [
        'shipped_at'           => 'datetime',
        'confirmation_sent_at' => 'datetime',
        'purchase_tracked_at'  => 'datetime',
        'meta_event_sent_at'   => 'datetime',
        'payment_requested_at' => 'datetime',
        'stripe_livemode'      => 'boolean',
        'paypal_livemode'      => 'boolean',
    ];

    /**
     * Whether an admin can still chase this order for payment: the money is
     * outstanding and the order is alive. A cancelled order is neither.
     */
    public function awaitingPayment(): bool
    {
        return $this->payment_status !== 'paid' && $this->status !== 'cancelled';
    }

    /**
     * The order's pay-link token, minted on first use.
     *
     * Kept for the life of the order rather than regenerated per email, so a
     * customer who digs out the first reminder after a second one was sent still
     * lands on a working page.
     */
    public function ensurePaymentToken(): string
    {
        if (! $this->payment_token) {
            $this->forceFill(['payment_token' => Str::random(48)])->save();
        }

        return $this->payment_token;
    }

    /** Null until a token exists — call ensurePaymentToken() before emailing it. */
    public function getPayUrlAttribute(): ?string
    {
        return $this->payment_token ? url('/pay/' . $this->payment_token) : null;
    }

    /** A Stripe order taken against test keys — not real money. */
    public function isStripeTestOrder(): bool
    {
        return $this->payment_method === 'stripe' && $this->stripe_livemode === false;
    }

    /**
     * 'live' | 'test' | null. Null covers COD and any Stripe order placed before
     * the column existed, where the mode genuinely isn't known.
     */
    /** The order status in words for people: "out_for_delivery" reads "Out for delivery". */
    public function statusLabel(): string
    {
        return ucfirst(str_replace('_', ' ', (string) $this->status));
    }

    /** How the customer paid, in words for them: the card processor is never named. */
    public function paymentLabel(): string
    {
        return ['stripe' => 'Card', 'paypal' => 'PayPal', 'cod' => 'Cash on delivery', 'gift_card' => 'Gift card'][$this->payment_method] ?? ucfirst(str_replace('_', ' ', (string) $this->payment_method));
    }

    public function getStripeModeAttribute(): ?string
    {
        if ($this->payment_method !== 'stripe' || $this->stripe_livemode === null) {
            return null;
        }

        return $this->stripe_livemode ? 'live' : 'test';
    }

    public function scopeStripeTest($query)
    {
        return $query->where('payment_method', 'stripe')->where('stripe_livemode', false);
    }

    public function scopeStripeLive($query)
    {
        return $query->where('payment_method', 'stripe')->where('stripe_livemode', true);
    }

    /** A PayPal order taken against sandbox credentials — not real money. */
    public function isPaypalSandboxOrder(): bool
    {
        return $this->payment_method === 'paypal' && $this->paypal_livemode === false;
    }

    /**
     * 'live' | 'sandbox' | null, mirroring stripe_mode above.
     */
    public function getPaypalModeAttribute(): ?string
    {
        if ($this->payment_method !== 'paypal' || $this->paypal_livemode === null) {
            return null;
        }

        return $this->paypal_livemode ? 'live' : 'sandbox';
    }

    /** No real money changed hands — a Stripe test charge or a PayPal sandbox capture. */
    public function isTestOrder(): bool
    {
        return $this->isStripeTestOrder() || $this->isPaypalSandboxOrder();
    }

    /** Every sandbox/test order, regardless of gateway. */
    public function scopeTestOrders($query)
    {
        return $query->where(function ($q) {
            $q->where(function ($s) {
                $s->where('payment_method', 'stripe')->where('stripe_livemode', false);
            })->orWhere(function ($s) {
                $s->where('payment_method', 'paypal')->where('paypal_livemode', false);
            });
        });
    }

    /**
     * Real orders only — sandbox/test payments carry no money and must not reach
     * the revenue figures. Null is kept in, since COD orders and pre-column
     * orders are real; only an explicit false is excluded.
     */
    public function scopeExcludingTestOrders($query)
    {
        return $query
            ->where(function ($q) {
                $q->whereNull('stripe_livemode')->orWhere('stripe_livemode', true);
            })
            ->where(function ($q) {
                $q->whereNull('paypal_livemode')->orWhere('paypal_livemode', true);
            });
    }

    public function items()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function deliveryProofs()
    {
        return $this->hasMany(DeliveryProof::class)->latest('id');
    }

    /**
     * State and country are stored as codes; the display names live in
     * config/checkout.php. Orders taken before those columns existed have no
     * code at all, so every accessor here degrades to null rather than
     * inventing a location.
     */
    public function getCountryLabelAttribute(): ?string
    {
        return $this->country
            ? config("checkout.countries.{$this->country}.label", $this->country)
            : null;
    }

    public function getStateLabelAttribute(): ?string
    {
        if (! $this->state) {
            return null;
        }

        return config("checkout.countries.{$this->country}.subdivisions.{$this->state}", $this->state);
    }

    /**
     * The address as it would be written on a label, skipping anything missing
     * so an older order doesn't render stray commas.
     */
    public function getFormattedAddressAttribute(): string
    {
        $cityLine = collect([
            $this->city,
            $this->state_label,
        ])->filter()->implode(', ');

        return collect([
            $this->address,
            $this->address2,
            trim($cityLine.' '.$this->zip),
            $this->country_label,
        ])->map(fn ($line) => trim((string) $line))->filter()->implode("\n");
    }
}
