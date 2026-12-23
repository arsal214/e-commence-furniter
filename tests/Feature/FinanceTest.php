<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Payout;
use App\Models\Seller;
use App\Models\Shipment;
use App\Models\User;
use App\Services\PayoutService;
use App\Services\StripeTransfers;
use App\Support\StoreSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinanceTest extends TestCase
{
    use RefreshDatabase;

    private StripeTransfers $stripe;

    private Seller $seller;

    protected function setUp(): void
    {
        parent::setUp();
        $this->stripe = new class extends StripeTransfers {
            public array $sent = [];

            public array $withdrawn = [];

            public function transfer(Payout $payout, string $account): string
            {
                $this->sent[] = (float) $payout->amount;

                return 'tr_1';
            }

            public function balance(): array
            {
                return ['available' => 100.0 - array_sum($this->withdrawn), 'pending' => 0.0];
            }

            public function withdraw(float $amount, string $key): string
            {
                $this->withdrawn[] = $amount;

                return 'po_1';
            }

            public function withdrawals(): array
            {
                return [];
            }
        };
        $this->app->instance(StripeTransfers::class, $this->stripe);

        $this->seller = Seller::create(['user_id' => User::factory()->create()->id, 'store_name' => 'Shop', 'slug' => 'shop', 'owner_name' => 'O', 'stripe_account_id' => 'acct_1', 'onboarding_step' => 'done', 'status' => 'approved']);
        // $50 delivered and past its hold, $20 still on the way.
        foreach ([['delivered', 50, 5, now()->subDay()], ['shipped', 20, 2, null]] as $i => [$status, $gross, $fee, $release]) {
            $order = Order::create(['name' => 'B', 'email' => 'b@example.com', 'phone' => '1', 'city' => 'x', 'address' => 'a', 'payment_method' => 'stripe', 'payment_status' => 'paid',
                'subtotal' => $gross, 'shipping_cost' => 0, 'total' => $gross, 'status' => $status, 'shipping' => 'free', 'tracking_number' => "FRN-$i"]);
            Shipment::create(['order_id' => $order->id, 'seller_id' => $this->seller->id, 'status' => $status, 'gross' => $gross, 'fee' => $fee, 'net' => $gross - $fee, 'release_at' => $release]);
        }
    }

    public function test_manual_mode_sends_nothing_until_the_admin_pays(): void
    {
        StoreSettings::put('payouts_auto', 'off');
        app(PayoutService::class)->releaseDue();
        $this->assertSame([], $this->stripe->sent);

        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->get(route('admin.finance.index'))->assertOk()->assertSee('Shop')->assertSee('$45.00');
        $this->get(route('admin.finance.seller', $this->seller))->assertOk()->assertSee('FRN-0');
        $this->post(route('admin.finance.pay', $this->seller))->assertSessionHas('success');
        $this->post(route('admin.finance.pay', $this->seller))->assertSessionHas('error');
        $this->assertSame([45.0], $this->stripe->sent);
    }

    public function test_withdrawal_leaves_the_sellers_money_behind(): void
    {
        // Kept: 45 + 18 for the seller, and the 2 commission on the parcel that can still be refunded.
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->post(route('admin.finance.withdraw'))->assertSessionHas('success');
        $this->post(route('admin.finance.withdraw'))->assertSessionHas('error');
        $this->assertSame([35.0], $this->stripe->withdrawn);
    }

    public function test_only_admins_reach_finance(): void
    {
        $this->actingAs($this->seller->user)->post(route('admin.finance.withdraw'));
        $this->assertSame([], $this->stripe->withdrawn);
    }
}
