<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ShoppingListItem extends Model
{
    protected $fillable = ['shopping_list_id', 'product_id', 'qty_wanted', 'note'];

    public function list() { return $this->belongsTo(ShoppingList::class, 'shopping_list_id'); }
    public function product() { return $this->belongsTo(Product::class); }
}
