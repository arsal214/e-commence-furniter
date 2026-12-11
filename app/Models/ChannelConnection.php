<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ChannelConnection extends Model
{
    public const CHANNELS = ['ebay' => 'eBay', 'amazon' => 'Amazon'];

    protected $fillable = ['seller_id', 'channel', 'access_token', 'refresh_token', 'token_expires_at', 'account_ref', 'default_category_id',
        'sync_stock', 'pending_report', 'imported_at', 'synced_at', 'last_error'];

    protected $hidden = ['access_token', 'refresh_token'];

    protected $casts = ['access_token' => 'encrypted', 'refresh_token' => 'encrypted', 'token_expires_at' => 'datetime', 'sync_stock' => 'boolean',
        'imported_at' => 'datetime', 'synced_at' => 'datetime'];

    public function seller() { return $this->belongsTo(Seller::class); }
    public function listings() { return $this->hasMany(ChannelListing::class); }
    public function label(): string { return self::CHANNELS[$this->channel] ?? $this->channel; }
}
