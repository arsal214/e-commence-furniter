<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Seller extends Model
{

    /** Days a delivered parcel's money is held before it can be paid out, the same for every seller. */
    public const HOLD_DAYS = 3;

    public const PAYOUT_SCHEDULES = ['daily' => 'Daily', 'weekly' => 'Weekly (every Monday)', 'monthly' => 'Monthly (on the 1st)'];

    /** Delivered-sales thresholds (checked top-down). */
    public const LEVELS = [
        'elite'  => ['min' => 50000],
        'top'    => ['min' => 10000],
        'rising' => ['min' => 1000],
        'new'    => ['min' => 0],
    ];

    protected $fillable = [
        'user_id', 'store_name', 'slug', 'business_name', 'business_type', 'ein', 'state', 'business_phone', 'address', 'city', 'zip',
        'main_category', 'owner_name', 'owner_title', 'owner_email', 'owner_phone', 'owner_dob', 'owner_ssn_last4', 'owner_address',
        'onboarding_step', 'submitted_at', 'logo', 'about', 'status', 'admin_note', 'approved_at', 'saved_replies', 'email_prefs', 'pickup_city',
        'payout_schedule', 'level', 'delivered_sales', 'points', 'subscription_status', 'stripe_customer_id', 'stripe_subscription_id', 'subscription_event_at',
        'referral_code', 'referred_by', 'referral_credited_at', 'sale_percent', 'sale_active', 'ads_active', 'ads_daily_budget',
        'stripe_account_id', 'stripe_payouts_enabled', 'stripe_requirements', 'identity_session_id', 'identity_status', 'identity_error', 'handling_days', 'return_window_days', 'return_shipping_payer', 'free_shipping_over',
        'vacation_mode', 'vacation_message', 'vacation_until', 'low_stock_at', 'low_stock_mailed_at',
    ];

    protected $casts = [
        'saved_replies' => 'array', 'email_prefs' => 'array',
        'approved_at' => 'datetime',
        'submitted_at' => 'datetime',
        'subscription_event_at' => 'datetime',
        'referral_credited_at' => 'datetime',
        'sale_active' => 'boolean',
        'stripe_payouts_enabled' => 'boolean',
        'ads_active' => 'boolean',
        'ads_daily_budget' => 'decimal:2',
        'owner_dob' => 'encrypted',
        'owner_ssn_last4' => 'encrypted',
        'delivered_sales' => 'decimal:2',
        'free_shipping_over' => 'decimal:2',
        'vacation_mode' => 'boolean',
        'vacation_until' => 'date',
        'low_stock_mailed_at' => 'datetime',
    ];

    /** Sign-up steps in order. A seller can open any step up to the one they have reached. */
    public const STEPS = ['verify', 'business', 'owner', 'bank', 'done'];

    protected static function booted(): void
    {
        static::creating(function (Seller $s) {
            $s->uuid ??= Str::upper((string) Str::uuid());
        });
    }

    public static function idFromRef(string|int|null $ref): ?int
    {
        $ref = trim((string) $ref);
        if ($ref === '' || strlen($ref) > 40) {
            return null;
        }

        return ctype_digit($ref) ? static::whereKey((int) $ref)->value('id') : static::where('uuid', Str::upper($ref))->value('id');
    }

    /** The store's public address: /stores/{slug}/page/{uuid}. The uuid, not the row id, identifies it. */
    public function url(): string
    {
        return route('store.show', [$this->slug, $this->uuid]);
    }

    public function coupons()
    {
        return $this->hasMany(SellerCoupon::class);
    }

    public function stepIndex(): int
    {
        return (int) array_search($this->onboarding_step, self::STEPS, true);
    }

    /** Move forward only; going back through a form never rewinds progress. */
    public function advanceTo(string $step): void
    {
        if (array_search($step, self::STEPS, true) > $this->stepIndex()) {
            $this->update(['onboarding_step' => $step]);
        }
    }

    public static function levelFor(float $deliveredSales): string
    {
        foreach (self::LEVELS as $name => $rule) {
            if ($deliveredSales >= $rule['min']) {
                return $name;
            }
        }
        return 'new';
    }

    public function payoutsOn(\Illuminate\Support\Carbon $day): bool
    {
        return match ($this->payout_schedule) {
            'weekly' => $day->isMonday(),
            'monthly' => $day->day === 1,
            default => true,
        };
    }

    /** The first 06:00 payout run at or after $from that falls on this seller's schedule. */
    public function payoutDate(\Illuminate\Support\Carbon $from): \Illuminate\Support\Carbon
    {
        $day = $from->copy()->setTime(6, 0);
        while ($day->lt($from) || ! $this->payoutsOn($day)) {
            $day->addDay();
        }

        return $day;
    }

    /** Buyers see a store only when it is approved. */
    /** Emails a seller may switch off. Orders, payouts, disputes and account notices always go out. */
    public const EMAIL_CHOICES = ['messages' => 'A buyer sends you a message', 'low_stock' => 'Daily low-stock summary', 'unsold' => 'An auction ends without a sale'];

    public function wantsEmail(string $key): bool
    {
        return ($this->email_prefs[$key] ?? true) !== false;
    }

    public function isLive(): bool
    {
        return $this->status === 'approved';
    }

    public function scopeLive($query)
    {
        return $query->where('sellers.status', 'approved');
    }

    public function user()       { return $this->belongsTo(User::class); }
    public function products()   { return $this->hasMany(Product::class); }
    public function policies()   { return $this->hasMany(SellerPolicy::class); }
    public function offers()     { return $this->hasMany(Offer::class); }
    public function feedback()   { return $this->hasMany(SellerFeedback::class); }
    public function members() { return $this->hasMany(SellerMember::class); }
    public function channelConnections() { return $this->hasMany(ChannelConnection::class); }

    public function sections()   { return $this->hasMany(StoreSection::class)->orderBy('sort_order')->orderBy('name'); }

    /** eBay-style score: share of 4-5 star ratings, and how many ratings. Null when there are none yet. */
    public function feedbackScore(): ?array
    {
        $all = $this->feedback()->selectRaw('COUNT(*) n, SUM(CASE WHEN rating >= 4 THEN 1 ELSE 0 END) good, AVG(rating) avg')->first();

        return $all && $all->n ? ['count' => (int) $all->n, 'positive' => (int) round($all->good / $all->n * 100), 'avg' => round((float) $all->avg, 1)] : null;
    }

    /** Away: listings are hidden until the seller returns. An end date that has passed switches it off by itself. */
    public function onVacation(): bool
    {
        return $this->vacation_mode && (! $this->vacation_until || $this->vacation_until->gte(today()));
    }
    public function documents()  { return $this->hasMany(SellerDocument::class); }
    public function payouts()    { return $this->hasMany(Payout::class); }
    public function disputes()   { return $this->hasMany(Dispute::class); }
    public function orderItems() { return $this->hasMany(OrderItem::class); }
}
