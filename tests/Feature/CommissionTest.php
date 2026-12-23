<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Seller;
use App\Models\Shipment;
use App\Models\User;
use App\Services\ShipmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CommissionTest extends TestCase
{
    use RefreshDatabase;

    private function seller(string $slug, array $extra = []): Seller
    {
        return Seller::create($extra + ['user_id' => User::factory()->create()->id, 'store_name' => $slug, 'slug' => $slug, 'owner_name' => 'O', 'onboarding_step' => 'done', 'status' => 'approved']);
    }

    public function test_a_sale_carries_ten_percent_and_a_promoted_seller_eleven(): void
    {
        $plain = $this->seller('plain');
        $promoted = $this->seller('promoted', ['ads_active' => true]);
        $order = Order::create(['name' => 'B', 'email' => 'b@example.com', 'phone' => '1', 'city' => 'x', 'address' => 'a', 'payment_method' => 'stripe', 'payment_status' => 'paid',
            'subtotal' => 200, 'shipping_cost' => 0, 'total' => 200, 'status' => 'processing', 'shipping' => 'free', 'tracking_number' => 'FRN-1']);
        foreach ([$plain, $promoted] as $s) {
            $order->items()->create(['seller_id' => $s->id, 'name' => 'Chair', 'price' => 100, 'qty' => 1, 'total' => 100]);
        }

        app(ShipmentService::class)->createForOrder($order);

        $this->assertSame(['10.00', '90.00'], [Shipment::where('seller_id', $plain->id)->value('fee'), Shipment::where('seller_id', $plain->id)->value('net')]);
        $this->assertSame(['11.00', '89.00'], [Shipment::where('seller_id', $promoted->id)->value('fee'), Shipment::where('seller_id', $promoted->id)->value('net')]);
    }

    public function test_an_order_marked_paid_by_hand_still_takes_commission_once(): void
    {
        $seller = $this->seller('manual');
        $order = Order::create(['name' => 'B', 'email' => 'b@example.com', 'phone' => '1', 'city' => 'x', 'address' => 'a', 'payment_method' => 'paypal', 'payment_status' => 'pending',
            'subtotal' => 40, 'shipping_cost' => 0, 'total' => 40, 'status' => 'pending', 'shipping' => 'free', 'tracking_number' => 'FRN-2']);
        $order->items()->create(['seller_id' => $seller->id, 'name' => 'Lamp', 'price' => 40, 'qty' => 1, 'total' => 40]);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->put("/admin/orders/{$order->id}", ['payment_status' => 'paid']);
        $this->actingAs($admin)->put("/admin/orders/{$order->id}", ['payment_status' => 'paid']);

        $this->assertSame('4.00', Shipment::sole()->fee);
    }

    public function test_the_cancel_command_stops_every_subscription_of_a_seller(): void
    {
        $this->seller('old', ['stripe_customer_id' => 'cus_1']);
        config(['services.stripe.secret' => 'sk_test_x']);
        $stripe = new class extends \Stripe\StripeClient {
            public object $subs;

            public function __construct()
            {
                $this->subs = new class {
                    public array $cancelled = [];

                    public function all(array $p): object { return (object) ['data' => [(object) ['id' => 'sub_1'], (object) ['id' => 'sub_2']]]; }

                    public function cancel(string $id): void { $this->cancelled[] = $id; }
                };
            }

            public function __get($name) { return $this->subs; }
        };
        $this->app->instance(\Stripe\StripeClient::class, $stripe);

        $this->artisan('seller:cancel-plans', ['--force' => true])->assertSuccessful();

        $this->assertSame(['sub_1', 'sub_2'], $stripe->subs->cancelled);
        $this->assertSame('cancelled', Seller::sole()->subscription_status);
    }

    public function test_sign_up_goes_from_the_email_code_straight_to_business_details(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        $this->post('/sell/signup', ['first_name' => 'A', 'last_name' => 'B', 'email' => 'new@example.com', 'phone' => '9294699864', 'password' => 'secret-pass-1', 'agree' => '1'])
            ->assertRedirect(route('seller.verify'));
        $user = User::where('email', 'new@example.com')->sole();
        $user->forceFill(['email_verified_at' => now()])->save();
        $user->seller->advanceTo('business');

        $this->actingAs($user->fresh())->get('/sell/business')->assertOk()->assertSee('Step 2 of 5');
        $this->get('/seller')->assertRedirect(route('seller.business'));
        $this->get('/sell/plan')->assertNotFound();
    }

    public function test_an_approved_store_is_live_without_a_subscription_and_pages_render(): void
    {
        $seller = $this->seller('shop');
        $this->assertTrue($seller->isLive());
        $this->assertSame(1, Seller::live()->count());

        $this->get('/sell')->assertOk()->assertSee('10% commission')->assertSee('11%')->assertDontSee('19.99');
        $this->get('/sell/pricing')->assertOk()->assertDontSee('19.99');
        $this->get('/seller-agreement')->assertOk()->assertDontSee('19.99');

        $this->actingAs($seller->user);
        foreach (['/seller', '/seller/billing', '/seller/levels', '/seller/marketing', '/seller/orders', '/seller/payouts', '/seller/help'] as $url) {
            $this->get($url)->assertOk()->assertDontSee('19.99');
        }

        $admin = User::factory()->create(['role' => 'admin']);
        foreach (['/admin', '/admin/sellers?tab=all', "/admin/sellers/{$seller->id}"] as $url) {
            $this->actingAs($admin)->get($url)->assertOk()->assertDontSee('19.99');
        }
    }
}
