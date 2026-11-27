<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RiskCase extends Model
{
    public const TYPES = ['chargeback' => 'Bank chargeback', 'fraud_warning' => 'Early fraud warning', 'review' => 'Radar review'];

    protected $fillable = ['order_id', 'type', 'stripe_id', 'status', 'reason', 'amount', 'due_by', 'evidence_submitted_at', 'note', 'livemode', 'resolved_at'];

    protected $casts = ['amount' => 'decimal:2', 'due_by' => 'datetime', 'evidence_submitted_at' => 'datetime', 'resolved_at' => 'datetime', 'livemode' => 'boolean'];

    public function order() { return $this->belongsTo(Order::class); }

    /** Orders whose money must not move to sellers yet. */
    public static function heldOrderIds()
    {
        return static::where('status', 'open')->whereNotNull('order_id')->pluck('order_id');
    }

    public static function holds(int $orderId): bool
    {
        return static::where('status', 'open')->where('order_id', $orderId)->exists();
    }
}
