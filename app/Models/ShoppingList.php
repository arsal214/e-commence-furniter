<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** A named list or gift registry; public ones are shared by link. */
class ShoppingList extends Model
{
    public const MAX_PER_USER = 20;
    public const MAX_ITEMS = 200;

    protected $fillable = ['user_id', 'name', 'type', 'is_public', 'event_date', 'address_id'];

    protected $casts = ['is_public' => 'boolean', 'event_date' => 'date'];

    protected static function booted(): void
    {
        static::creating(fn (self $l) => $l->uuid ??= (string) Str::uuid());
    }

    public function user() { return $this->belongsTo(User::class); }
    public function items() { return $this->hasMany(ShoppingListItem::class); }
    public function address() { return $this->belongsTo(UserAddress::class); }

    /** The registry from the cart that can ship gifts to its owner, if any. */
    public static function shippableFromCart(array $items): ?self
    {
        $ids = array_filter(array_column($items, 'list_id'));

        return $ids ? self::with('address', 'user:id,name')->whereIn('id', $ids)->where('type', 'registry')->whereNotNull('address_id')->first() : null;
    }

    public function url(): string { return route('lists.show', $this->uuid); }
}
