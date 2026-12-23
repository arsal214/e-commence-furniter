<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Order;
use App\Models\Product;
use App\Models\Seller;
use App\Models\Shipment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MobileApiTest extends TestCase
{
    use RefreshDatabase;

    private function seller(): Seller
    {
        return Seller::create(['user_id' => User::factory()->create(['role' => 'seller'])->id, 'store_name' => 'Shop', 'slug' => 'shop', 'owner_name' => 'O', 'onboarding_step' => 'done', 'status' => 'approved']);
    }

    private function product(Seller $seller, array $x = []): Product
    {
        $cat = Category::firstOrCreate(['slug' => 'misc'], ['name' => 'Misc', 'is_active' => true]);

        return Product::create($x + ['name' => 'Mug', 'slug' => 'mug', 'price' => 20, 'stock' => 5, 'category_id' => $cat->id, 'seller_id' => $seller->id, 'is_active' => true]);
    }

    private function address(): array
    {
        return ['name' => 'Bo', 'phone' => '5551234567', 'address' => '1 Main', 'city' => 'Austin', 'state' => 'TX', 'zip' => '78701', 'country' => 'US'];
    }

    public function test_two_factor_account_needs_its_code_before_a_token(): void
    {
        $user = User::factory()->create(['password' => bcrypt('secret123')]);
        $codes = $user->enableTwoFactor('JBSWY3DPEHPK3PXP');

        $r = $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'secret123'])->assertOk()->assertJsonPath('two_factor', true);
        $this->assertArrayNotHasKey('token', $r->json());
        $challenge = $r->json('challenge');

        $this->postJson('/api/v1/login/two-factor', ['challenge' => $challenge, 'code' => '000000'])->assertStatus(422);
        $this->postJson('/api/v1/login/two-factor', ['challenge' => $challenge, 'code' => $codes[0]])->assertOk()->assertJsonStructure(['token']);
    }

    public function test_token_expires(): void
    {
        $user = User::factory()->create(['password' => bcrypt('secret123')]);
        $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'secret123'])->assertOk();

        $this->assertNotNull($user->tokens()->first()->expires_at);
    }

    public function test_order_needs_option_prices_it_and_applies_coupon(): void
    {
        $seller = $this->seller();
        $p = $this->product($seller, ['colors' => ['Red', 'Blue']]);
        $p->variants()->create(['type' => 'color', 'value' => 'Red', 'price' => 30, 'stock' => 4, 'sort_order' => 0, 'is_active' => true]);
        $p->variants()->create(['type' => 'color', 'value' => 'Blue', 'price' => 20, 'stock' => 0, 'sort_order' => 1, 'is_active' => true]);
        $seller->coupons()->create(['code' => 'TEN', 'type' => 'percent', 'value' => 10, 'is_active' => true]);
        Sanctum::actingAs(User::factory()->create());
        $line = fn (array $x = []) => ['items' => [['slug' => 'mug', 'qty' => 2] + $x]] + $this->address();

        $this->postJson('/api/v1/orders', $line())->assertStatus(422);                                   // colour required
        $this->postJson('/api/v1/orders', $line(['color' => 'Blue']))->assertStatus(422);                 // that colour is sold out
        $this->postJson('/api/v1/orders', $line(['color' => 'Red']) + ['coupon' => 'NOPE'])->assertStatus(422);

        $this->postJson('/api/v1/orders', $line(['color' => 'Red']) + ['coupon' => 'TEN'])->assertOk();
        $o = Order::first();
        $this->assertEquals(60.0, (float) $o->subtotal);   // variant price, not the base 20
        $this->assertEquals(6.0, (float) $o->coupon_discount);
        $this->assertEquals(54.0, (float) $o->total);
        $this->assertSame('Red', $o->items->first()->color);
        $this->assertEquals(6.0, (float) $o->items->first()->coupon_discount);
    }

    public function test_pay_endpoint_guards(): void
    {
        $buyer = User::factory()->create();
        $mk = fn ($uid, $tr, $paid) => Order::create($this->address() + ['user_id' => $uid, 'email' => 'a@b.co', 'payment_method' => 'stripe', 'payment_status' => $paid ? 'paid' : 'pending', 'shipping' => 'free', 'subtotal' => 20, 'total' => 20, 'status' => 'pending', 'tracking_number' => $tr]);
        $mk($buyer->id, 'FRN-PAID', true);
        $mk(User::factory()->create()->id, 'FRN-OTHER', false);

        Sanctum::actingAs($buyer);
        $this->postJson('/api/v1/orders/FRN-PAID/pay')->assertStatus(422);
        $this->postJson('/api/v1/orders/FRN-OTHER/pay')->assertNotFound();
    }

    public function test_google_and_apple_sign_in(): void
    {
        config(['services.google.client_id' => 'web-id']);
        \Illuminate\Support\Facades\Http::fake(['oauth2.googleapis.com/*' => \Illuminate\Support\Facades\Http::sequence()
            ->push(['aud' => 'web-id', 'sub' => 'g1', 'email' => 'g@x.co', 'email_verified' => 'true', 'name' => 'Gee'])
            ->push(['aud' => 'someone-elses', 'sub' => 'g1', 'email' => 'g@x.co', 'email_verified' => 'true'])]);
        $this->postJson('/api/v1/auth/google', ['id_token' => 't'])->assertOk()->assertJsonPath('user.email', 'g@x.co');
        $this->assertSame('g1', User::where('email', 'g@x.co')->value('google_id'));
        $this->postJson('/api/v1/auth/google', ['id_token' => 't'])->assertStatus(422);

        $cnf = is_file(dirname(PHP_BINARY) . '/extras/ssl/openssl.cnf') ? ['config' => dirname(PHP_BINARY) . '/extras/ssl/openssl.cnf'] : [];
        $key = openssl_pkey_new(['private_key_bits' => 2048] + $cnf);
        $key || $this->markTestSkipped('openssl cannot make a key here; the Google half passed');
        $d = openssl_pkey_get_details($key);
        $b64 = fn ($v) => rtrim(strtr(base64_encode($v), '+/', '-_'), '=');
        \Illuminate\Support\Facades\Http::fake(['appleid.apple.com/*' => \Illuminate\Support\Facades\Http::response(['keys' => [['kty' => 'RSA', 'kid' => 'k1', 'alg' => 'RS256', 'use' => 'sig', 'n' => $b64($d['rsa']['n']), 'e' => $b64($d['rsa']['e'])]]])]);
        $jwt = fn ($aud) => \Firebase\JWT\JWT::encode(['iss' => 'https://appleid.apple.com', 'aud' => $aud, 'sub' => 'a1', 'email' => 'a@x.co', 'email_verified' => 'true', 'exp' => time() + 600], $key, 'RS256', 'k1');
        $this->postJson('/api/v1/auth/apple', ['identity_token' => $jwt('com.evil.app')])->assertStatus(422);
        $this->postJson('/api/v1/auth/apple', ['identity_token' => $jwt('com.peytonghalib.app'), 'name' => 'Ay Pple'])->assertOk()->assertJsonPath('user.name', 'Ay Pple');
        $this->assertSame('a1', User::where('email', 'a@x.co')->value('apple_id'));
    }

    public function test_seller_ships_only_own_paid_parcel(): void
    {
        $seller = $this->seller();
        $other = Seller::create(['user_id' => User::factory()->create(['role' => 'seller'])->id, 'store_name' => 'B', 'slug' => 'b', 'owner_name' => 'O', 'onboarding_step' => 'done', 'status' => 'approved']);
        $order = Order::create($this->address() + ['email' => 'a@b.co', 'payment_method' => 'stripe', 'payment_status' => 'paid', 'shipping' => 'free', 'subtotal' => 20, 'total' => 20, 'status' => 'pending', 'tracking_number' => 'FRN-1']);
        $s = Shipment::create(['order_id' => $order->id, 'seller_id' => $seller->id, 'status' => 'pending', 'gross' => 20, 'fee' => 1, 'net' => 19]);

        Sanctum::actingAs($other->user);
        $this->postJson("/api/v1/seller/orders/{$s->id}/ship", ['carrier' => 'UPS', 'tracking' => '1Z999AA10'])->assertNotFound();

        Sanctum::actingAs($seller->user);
        $this->postJson("/api/v1/seller/orders/{$s->id}/ship", ['carrier' => 'UPS', 'tracking' => 'bad!'])->assertStatus(422);
        $this->postJson("/api/v1/seller/orders/{$s->id}/ship", ['carrier' => 'UPS', 'tracking' => '1Z999AA10'])->assertOk();
        $this->assertSame('shipped', $s->fresh()->status);
    }

    public function test_messages_are_private_to_the_two_sides(): void
    {
        $seller = $this->seller();
        $buyer = User::factory()->create();
        Sanctum::actingAs($buyer);
        $id = $this->postJson('/api/v1/conversations', ['seller' => 'shop', 'body' => 'Hi'])->assertOk()->json('id');

        Sanctum::actingAs($seller->user);
        $this->getJson('/api/v1/conversations')->assertJsonPath('0.unread', 1);
        $this->postJson("/api/v1/conversations/{$id}", ['body' => 'Hello'])->assertOk();

        Sanctum::actingAs(User::factory()->create());
        $this->getJson("/api/v1/conversations/{$id}")->assertNotFound();
    }

    public function test_delete_account_needs_password_and_erases(): void
    {
        $user = User::factory()->create(['password' => bcrypt('secret123')]);
        Sanctum::actingAs($user);

        $this->deleteJson('/api/v1/me', ['confirm' => 'DELETE', 'current_password' => 'wrong'])->assertStatus(422);
        $this->deleteJson('/api/v1/me', ['confirm' => 'DELETE', 'current_password' => 'secret123'])->assertNoContent();
        $this->assertNotNull($user->fresh()->banned_at);
    }

    public function test_forgot_password_never_reveals_whether_an_account_exists(): void
    {
        $a = $this->postJson('/api/v1/forgot-password', ['email' => 'nobody@example.com'])->assertOk()->json();
        $b = $this->postJson('/api/v1/forgot-password', ['email' => User::factory()->create()->email])->assertOk()->json();

        $this->assertSame($a, $b);
    }

    public function test_address_book_first_is_default_and_delete_promotes_another(): void
    {
        Sanctum::actingAs($user = User::factory()->create());
        $a = ['label' => 'Home', 'name' => 'Bo', 'address' => '1 Main', 'city' => 'Austin', 'state' => 'TX', 'zip' => '78701'];

        $this->postJson('/api/v1/addresses', ['zip' => 'abc'] + $a)->assertStatus(422);
        $first = $this->postJson('/api/v1/addresses', $a)->assertCreated()->json('id');
        $second = $this->postJson('/api/v1/addresses', ['label' => 'Work'] + $a)->assertCreated()->json('id');
        $this->assertTrue((bool) $user->addresses()->find($first)->is_default);
        $this->assertFalse((bool) $user->addresses()->find($second)->is_default);

        $this->deleteJson("/api/v1/addresses/{$first}")->assertNoContent();
        $this->assertTrue((bool) $user->addresses()->find($second)->is_default);

        Sanctum::actingAs(User::factory()->create());
        $this->deleteJson("/api/v1/addresses/{$second}")->assertNotFound(); // someone else's address
    }
}
