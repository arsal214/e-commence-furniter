<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Seller;
use App\Models\Shipment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** Every buyer and seller endpoint the app calls, hit once, so a broken one shows up here instead of on a phone. */
class MobileApiSmokeTest extends TestCase
{
    use RefreshDatabase;

    private function store(): array
    {
        $seller = Seller::create(['user_id' => User::factory()->create(['role' => 'seller'])->id, 'store_name' => 'Shop', 'slug' => 'shop', 'owner_name' => 'O', 'onboarding_step' => 'done', 'status' => 'approved']);
        $parent = Category::create(['name' => 'Home', 'slug' => 'home', 'is_active' => true]);
        $child = Category::create(['name' => 'Lamps', 'slug' => 'lamps', 'is_active' => true, 'parent_id' => $parent->id]);
        $p = Product::create(['name' => 'Desk lamp', 'slug' => 'desk-lamp', 'price' => 40, 'sale_price' => 30, 'stock' => 5, 'category_id' => $child->id, 'seller_id' => $seller->id, 'is_active' => true, 'description' => '<b>Bright</b>']);

        return [$seller, $p];
    }

    public function test_buyer_endpoints(): void
    {
        Storage::fake('public');
        [$seller, $p] = $this->store();

        $this->getJson('/api/v1/categories')->assertOk()->assertJsonFragment(['slug' => 'home']);
        $this->getJson('/api/v1/products')->assertOk()->assertJsonPath('data.0.slug', 'desk-lamp')->assertJsonPath('last_page', 1);
        $this->getJson('/api/v1/products?category=home')->assertJsonCount(1, 'data');      // a parent category includes its subcategories
        $this->getJson('/api/v1/products?q=zzz')->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/products/desk-lamp')->assertOk()->assertJsonPath('description', 'Bright')->assertJsonPath('seller.slug', 'shop')->assertJsonPath('wishlisted', false);
        $this->getJson('/api/v1/products/desk-lamp/quote')->assertOk()->assertJsonPath('stock', 5);
        $this->getJson('/api/v1/products/nope')->assertNotFound();
        $this->getJson('/api/v1/orders')->assertUnauthorized();

        $r = $this->postJson('/api/v1/register', ['name' => 'Bo Buyer', 'email' => 'bo@example.com', 'password' => 'secret123'])->assertOk();
        $this->withToken($r->json('token'));

        $this->postJson('/api/v1/wishlist/desk-lamp')->assertOk()->assertJsonPath('wishlisted', true);
        $this->getJson('/api/v1/wishlist')->assertJsonCount(1);
        $this->getJson('/api/v1/products/desk-lamp')->assertJsonPath('wishlisted', true);   // the public page knows who is asking

        $this->post('/api/v1/products/desk-lamp/reviews', ['rating' => 5, 'comment' => 'Great', 'photos' => [UploadedFile::fake()->image('a.jpg', 800, 800)]], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('review_count', 1);
        $d = $this->getJson('/api/v1/products/desk-lamp')->assertJsonPath('my_review.rating', 5)->json();
        $this->assertCount(1, $d['reviews'][0]['photos']);
        $this->postJson('/api/v1/products/desk-lamp/reviews', ['rating' => 9])->assertStatus(422);

        $this->postJson('/api/v1/orders', ['items' => [['slug' => 'desk-lamp', 'qty' => 1]], 'name' => 'Bo', 'phone' => '5551234567', 'address' => '1 Main', 'city' => 'Austin', 'state' => 'TX', 'zip' => '78701', 'country' => 'US'])
            ->assertOk()->assertJsonStructure(['order', 'total', 'pay_url']);
        $this->getJson('/api/v1/orders')->assertJsonCount(1, 'data');
        $no = Order::first()->tracking_number;
        $this->getJson("/api/v1/orders/{$no}")->assertOk()->assertJsonPath('items.0.qty', 1)->assertJsonPath('total', 30);   // the sale price, not the list price
        $this->getJson('/api/v1/orders/FRN-0')->assertNotFound();
        $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('is_seller', false);
        $this->patchJson('/api/v1/me', ['name' => 'Bobby'])->assertOk()->assertJsonPath('name', 'Bobby');
        $this->postJson('/api/v1/me/password', ['current_password' => 'secret123', 'password' => 'newsecret1'])->assertOk();
        $this->postJson('/api/v1/push-token', ['token' => 'ExponentPushToken[abc]'])->assertNoContent();
        $this->postJson('/api/v1/push-token', ['token' => 'junk'])->assertStatus(422);
    }

    public function test_seller_endpoints(): void
    {
        [$seller, $p] = $this->store();
        $buyer = User::factory()->create();
        $order = Order::create(['user_id' => $buyer->id, 'name' => 'Bo', 'email' => 'b@x.co', 'phone' => '1', 'address' => '1 Main', 'city' => 'Austin', 'state' => 'TX', 'zip' => '78701', 'country' => 'US',
            'payment_method' => 'stripe', 'payment_status' => 'paid', 'shipping' => 'free', 'subtotal' => 30, 'total' => 30, 'status' => 'pending', 'tracking_number' => 'FRN-9']);
        OrderItem::create(['order_id' => $order->id, 'product_id' => $p->id, 'seller_id' => $seller->id, 'name' => 'Desk lamp', 'price' => 30, 'qty' => 1, 'total' => 30]);
        $s = Shipment::create(['order_id' => $order->id, 'seller_id' => $seller->id, 'status' => 'pending', 'gross' => 30, 'fee' => 1.5, 'net' => 28.5]);

        Sanctum::actingAs($buyer);
        $this->getJson('/api/v1/seller/listings')->assertForbidden();   // a shopper is not a seller

        Sanctum::actingAs($seller->user);
        $this->getJson('/api/v1/seller/listings')->assertOk()->assertJsonPath('data.0.name', 'Desk lamp');
        $this->patchJson("/api/v1/seller/listings/{$p->id}", ['price' => 25, 'stock' => 9])->assertOk()->assertJsonPath('stock', 9);
        $this->assertEquals(25.0, (float) $p->fresh()->price);
        $this->assertNull($p->fresh()->sale_price);                       // old $30 sale is no longer a sale at $25
        $this->patchJson("/api/v1/seller/listings/{$p->id}", ['price' => 0])->assertStatus(422);
        $this->getJson('/api/v1/seller/orders')->assertOk()->assertJsonPath('data.0.items.0.qty', 1);
        $this->getJson('/api/v1/seller/payments')->assertOk()->assertJsonStructure(['nextAmount', 'payoutsHist']);
        $this->getJson('/api/v1/seller/analytics')->assertOk()->assertJsonStructure(['kpis', 'bars', 'lowStock']);

        $this->postJson("/api/v1/seller/orders/{$s->id}/ship", ['carrier' => 'UPS', 'tracking' => '1Z999AA10'])->assertOk();
        $this->getJson('/api/v1/seller/orders?tab=shipped')->assertJsonCount(1, 'data');
        $this->postJson("/api/v1/seller/orders/{$s->id}/delivered")->assertOk();

        Sanctum::actingAs($buyer);
        $this->getJson('/api/v1/orders/FRN-9')->assertOk()->assertJsonPath('parcels.0.status', 'delivered')->assertJsonPath('parcels.0.carrier', 'UPS');
    }

    public function test_a_banned_account_loses_its_token_at_once(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $this->getJson('/api/v1/me')->assertOk();

        $user->forceFill(['banned_at' => now()])->save();
        $this->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_checkout_only_ships_where_the_website_does(): void
    {
        $this->store();
        Sanctum::actingAs(User::factory()->create());
        $body = fn (array $x) => $x + ['items' => [['slug' => 'desk-lamp', 'qty' => 1]], 'name' => 'Bo', 'phone' => '5551234567', 'address' => '1 Main', 'city' => 'Austin', 'state' => 'TX', 'zip' => '78701', 'country' => 'US'];

        $this->postJson('/api/v1/orders', $body(['country' => 'ZZ']))->assertStatus(422);
        $this->postJson('/api/v1/orders', $body(['zip' => 'ABCDE']))->assertStatus(422);
        $this->postJson('/api/v1/orders', $body(['state' => 'XX']))->assertStatus(422);
        $this->postJson('/api/v1/orders', $body([]))->assertOk();
    }
}
