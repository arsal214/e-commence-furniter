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

    /** Any store in this set of seller ids that has blocked the user. */
    public static function anyBlocks(iterable $sellerIds, ?int $userId): bool
    {
        $ids = collect($sellerIds)->filter()->unique();

        return $userId && $ids->isNotEmpty() && static::whereIn('seller_id', $ids)->where('user_id', $userId)->exists();
    }

    public const MESSAGE = 'This seller is not accepting orders, offers or messages from your account.';
}
