<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SellerDocument extends Model
{
    protected $fillable = ['seller_id', 'type', 'path', 'stripe_file_id'];

    public function seller() { return $this->belongsTo(Seller::class); }
}
