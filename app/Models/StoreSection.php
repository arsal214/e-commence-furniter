<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A section of a seller's store, e.g. "Dining chairs". */
class StoreSection extends Model
{
    protected $fillable = ['seller_id', 'name', 'sort_order'];

    public function products() { return $this->hasMany(Product::class); }
}
