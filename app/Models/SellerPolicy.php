<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A named shipping or return policy a seller attaches to listings (eBay "business policies"). */
class SellerPolicy extends Model
{
    protected $fillable = ['seller_id', 'type', 'name', 'handling_days', 'services', 'shipping_cost', 'shipping_cost_each', 'accepts_returns', 'return_window_days', 'return_shipping_payer', 'is_default'];

    protected $casts = ['accepts_returns' => 'boolean', 'is_default' => 'boolean'];

    public function seller() { return $this->belongsTo(Seller::class); }

    /** One line a shopper reads on the product page. */
    public function summary(): string
    {
        if ($this->type === 'shipping') {
            return "Ships within {$this->handling_days} business " . str('day')->plural((int) $this->handling_days) . ($this->services ? " via {$this->services}" : '')
                . ((float) $this->shipping_cost > 0 ? ' · $' . number_format((float) $this->shipping_cost, 2) . ' shipping' : ' · free shipping');
        }

        return $this->accepts_returns
            ? "{$this->return_window_days}-day returns, " . ($this->return_shipping_payer === 'seller' ? 'seller pays return shipping' : 'buyer pays return shipping')
            : 'No returns (damaged or wrong items are always covered)';
    }
}
