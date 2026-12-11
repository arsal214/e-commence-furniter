<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ChannelListing extends Model
{
    protected $fillable = ['channel_connection_id', 'product_id', 'external_id', 'last_qty', 'exported'];

    protected $casts = ['exported' => 'boolean'];

    public function connection() { return $this->belongsTo(ChannelConnection::class, 'channel_connection_id'); }
    public function product() { return $this->belongsTo(Product::class); }
}
