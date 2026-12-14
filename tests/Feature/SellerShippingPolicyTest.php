<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Product;
use App\Models\Seller;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SellerShippingPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_product_stock_follows_its_options(): void
    {
        $cat = Category::create(['name' => 'Socks', 'slug' => 'socks', 'is_active' => true]);
        $p = Product::create(['name' => 'Sock', 'slug' => 'sock', 'price' => 10, 'stock' => 0, 'category_id' => $cat->id]);
        foreach ([['color', 'red', 3], ['color', 'blue', 0], ['size', 'S', 5]] as [$type, $value, $stock]) {
            $p->variants()->create(['type' => $type, 'value' => $value, 'price' => 10, 'stock' => $stock, 'sort_order' => 0, 'is_active' => true]);
        }
        $p->syncStockFromVariants();

        $this->assertSame(3, (int) $p->fresh()->stock);
    }

    public function test_listing_ships_at_its_own_price_else_the_sellers_policy(): void
    {
        $cat = Category::create(['name' => 'Lamps', 'slug' => 'lamps', 'is_active' => true]);
        $seller = Seller::create(['user_id' => User::factory()->create(['role' => 'seller'])->id, 'store_name' => 'S', 'slug' => 's', 'owner_name' => 'O', 'onboarding_step' => 'done', 'status' => 'approved']);
        $make = fn (string $n, array $x = []) => Product::create($x + ['name' => $n, 'slug' => $n, 'price' => 10, 'stock' => 8, 'category_id' => $cat->id, 'seller_id' => $seller->id]);
        $plain = $make('plain');
        $this->assertSame(0.0, $plain->shippingFor(2));

        $default = $seller->policies()->create(['type' => 'shipping', 'name' => 'Std', 'handling_days' => 2, 'shipping_cost' => 6, 'shipping_cost_each' => 2, 'is_default' => true]);
        $big = $seller->policies()->create(['type' => 'shipping', 'name' => 'Big', 'handling_days' => 5, 'shipping_cost' => 20]);

        $this->assertSame(8.0, $plain->fresh()->shippingFor(2));
        $this->assertSame(40.0, $make('big', ['shipping_policy_id' => $big->id])->shippingFor(2));
        $this->assertSame(0.0, $make('free', ['shipping_cost' => 0])->shippingFor(2));
        $this->assertStringContainsString('$6.00 shipping', $default->summary());
    }
}
