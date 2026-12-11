<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A buyer's rating of a seller for one order. */
class SellerFeedback extends Model
{
    protected $table = 'seller_feedback';

    protected $fillable = ['seller_id', 'user_id', 'order_id', 'rating', 'comment', 'seller_reply'];

    public function seller() { return $this->belongsTo(Seller::class); }
    public function user()   { return $this->belongsTo(User::class); }
    public function order()  { return $this->belongsTo(Order::class); }
}
