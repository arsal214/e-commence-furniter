<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderItem extends Model
{
    protected $fillable = ['order_id', 'product_id', 'name', 'color', 'size', 'sku', 'price', 'qty', 'total', 'bundle_id', 'bundle_name', 'seller_id', 'payout_id', 'coupon_discount', 'offer_id', 'shipping', 'service', 'personalization', 'shopping_list_id'];

    public function seller()
    {
        return $this->belongsTo(Seller::class);
    }

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }
}
