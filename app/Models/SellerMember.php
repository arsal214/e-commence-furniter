<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A person who helps run a store, with the parts of Seller Center their role opens. */
class SellerMember extends Model
{
    public const MAX_PER_STORE = 10;

    public const ROLES = [
        'manager' => 'Manager: everything except payouts, fees, settings and team',
        'listings' => 'Listings: products, offers, questions, policies, storefront',
        'orders' => 'Orders: orders, labels, refunds, returns, messages',
    ];

    /** Route-name patterns each role may open. The owner opens everything. */
    public const ACCESS = [
        'manager' => ['seller.dashboard', 'seller.products*', 'seller.orders*', 'seller.offers*', 'seller.questions*', 'seller.messages*', 'seller.marketing', 'seller.marketing.coupons*',
            'seller.marketing.sale', 'seller.performance', 'seller.reviews*', 'seller.storefront*', 'seller.sections*', 'seller.policies*', 'seller.levels', 'seller.help'],
        'listings' => ['seller.dashboard', 'seller.products*', 'seller.offers*', 'seller.questions*', 'seller.policies*', 'seller.storefront*', 'seller.sections*', 'seller.help'],
        'orders' => ['seller.dashboard', 'seller.orders*', 'seller.messages*', 'seller.help'],
    ];

    protected $fillable = ['seller_id', 'user_id', 'role'];

    public function seller() { return $this->belongsTo(Seller::class); }
    public function user() { return $this->belongsTo(User::class); }

    public function allows(string $routeName): bool
    {
        return collect(self::ACCESS[$this->role] ?? [])->contains(fn ($p) => \Illuminate\Support\Str::is($p, $routeName));
    }
}
