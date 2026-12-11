<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Seller;
use App\Models\User;
use App\Services\CartService;
use App\Services\ShippingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShippingFeeTest extends TestCase
{
    use RefreshDatabase;

    public function test_platform_flat_rate_only_applies_to_house_products(): void
    {
        config(['checkout.shipping_fee_enabled' => true, 'checkout.free_shipping_threshold' => 35, 'checkout.flat_shipping_rate' => 4.99]);
        $cat = Category::create(['name' => 'Lamps', 'slug' => 'lamps', 'is_active' => true]);
        $seller = Seller::create(['user_id' => User::factory()->create()->id, 'store_name' => 'S', 'slug' => 's', 'owner_name' => 'O', 'onboarding_step' => 'done', 'status' => 'approved']);
        $sellerItem = Product::create(['name' => 'Seller lamp', 'slug' => 'seller-lamp', 'price' => 10, 'stock' => 8, 'category_id' => $cat->id, 'seller_id' => $seller->id]);
        $houseItem = Product::create(['name' => 'House lamp', 'slug' => 'house-lamp', 'price' => 10, 'stock' => 8, 'category_id' => $cat->id]);
        $cart = app(CartService::class);
        $shipping = app(ShippingService::class);

        $cart->add($sellerItem, 1, null, null);
        $this->assertSame(0.0, $shipping->cost(10)); // seller items: Seller Center shipping only

        $cart->add($houseItem, 1, null, null);
        $this->assertSame(4.99, $shipping->cost(20)); // house item under threshold still pays the flat rate
    }
}
