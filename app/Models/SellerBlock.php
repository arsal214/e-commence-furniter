<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A buyer a seller has blocked: they cannot buy, bid, offer or message that store. */
class SellerBlock extends Model
{
    protected $fillable = ['seller_id', 'user_id', 'reason'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public static function blocks(?int $sellerId, ?int $userId): bool
    {
        return $sellerId && $userId && static::where('seller_id', $sellerId)->where('user_id', $userId)->exists();
    }
}
