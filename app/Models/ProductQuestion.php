<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A shopper's public question on a listing and the seller's answer. */
class ProductQuestion extends Model
{
    protected $fillable = ['product_id', 'user_id', 'question', 'answer', 'answered_at', 'is_hidden'];

    protected $casts = ['answered_at' => 'datetime', 'is_hidden' => 'boolean'];

    public function product() { return $this->belongsTo(Product::class); }
    public function user()    { return $this->belongsTo(User::class); }
}
