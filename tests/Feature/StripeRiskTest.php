<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\SellerController;
use App\Models\Order;
use App\Models\Payout;
use App\Models\RiskCase;
use App\Models\Seller;
use App\Models\Shipment;
use App\Models\User;
use App\Services\PayoutService;
use App\Services\StripeTransfers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class StripeRiskTest extends TestCase
{
    use RefreshDatabase;

    private object $stripe;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['services.stripe.webhook_secret' => 'whsec_platform', 'services.stripe.connect_webhook_secret' => 'whsec_connect', 'services.stripe.secret' => null]);

        $this->stripe = new class extends StripeTransfers {
            public array $sent = [];
            public array $reversed = [];
            public bool $timeout = false;
            public ?string $existing = null;

            public function transfer(Payout $payout, string $account): string
            {
                if ($this->timeout) {
                    throw new \Stripe\Exception\ApiConnectionException('timeout');
                }
                $this->sent[] = (float) $payout->amount;

                return 'tr_1';
            }

            public function find(Payout $payout): ?string
            {
                return $this->existing;
            }

            public function reverse(string $transferId, float $amount, string $key): string
            {
                $this->reversed[] = [$transferId, $amount];

                return 'trr_1';
            }
        };
        $this->app->instance(StripeTransfers::class, $this->stripe);
    }

    private function parcel(): array
    {
        $seller = Seller::create(['user_id' => User::factory()->create()->id, 'store_name' => 'S', 'slug' => 's', 'stripe_account_id' => 'acct_1', 'onboarding_step' => 'done']);
        $order = Order::create(['name' => 'B', 'email' => 'b@example.com', 'phone' => '1', 'city' => 'x', 'address' => 'a', 'payment_method' => 'stripe', 'payment_status' => 'paid',
            'stripe_payment_intent' => 'pi_1', 'subtotal' => 100, 'shipping_cost' => 0, 'total' => 100, 'status' => 'delivered', 'shipping' => 'free', 'tracking_number' => 'FRN-1']);
        $shipment = Shipment::create(['order_id' => $order->id, 'seller_id' => $seller->id, 'status' => 'delivered', 'gross' => 100, 'fee' => 3.2, 'net' => 96.8, 'release_at' => now()->subDay()]);

        return [$seller, $order, $shipment];
    }

    private function hook(string $type, array $object, string $secret = 'whsec_platform')
    {
        $body = json_encode(['id' => 'evt_' . uniqid(), 'object' => 'event', 'type' => $type, 'created' => time(), 'livemode' => false, 'data' => ['object' => $object]]);
        $t = time();
        $sig = "t={$t},v1=" . hash_hmac('sha256', "{$t}.{$body}", $secret);

        return $this->call('POST', '/stripe/webhook', [], [], [], ['HTTP_STRIPE_SIGNATURE' => $sig, 'CONTENT_TYPE' => 'application/json'], $body);
    }

    private function dispute(string $status): array
    {
        return ['id' => 'dp_1', 'object' => 'dispute', 'payment_intent' => 'pi_1', 'amount' => 10000, 'reason' => 'fraudulent', 'status' => $status, 'evidence_details' => ['due_by' => time() + 86400]];
    }

    public function test_open_chargeback_holds_the_payout_and_a_win_releases_it(): void
    {
        $this->parcel();
        $this->hook('charge.dispute.created', $this->dispute('needs_response'))->assertOk();

        app(PayoutService::class)->releaseDue();
        $this->assertSame([], $this->stripe->sent);

        $this->hook('charge.dispute.closed', $this->dispute('won'))->assertOk();
        $this->hook('charge.dispute.updated', $this->dispute('needs_response'))->assertOk(); // late event
        $this->assertSame('won', RiskCase::sole()->status);

        app(PayoutService::class)->releaseDue();
        $this->assertSame([96.8], $this->stripe->sent);
    }

    public function test_lost_chargeback_reverses_a_paid_transfer_only_once(): void
    {
        [, , $shipment] = $this->parcel();
        app(PayoutService::class)->releaseDue();

        $this->hook('charge.dispute.closed', $this->dispute('lost'))->assertOk();
        $this->hook('charge.dispute.closed', $this->dispute('lost'))->assertOk();

        $this->assertSame([['tr_1', 96.8]], $this->stripe->reversed);
        $this->assertSame('refunded', $shipment->fresh()->status);
    }

    public function test_dashboard_refund_and_fraud_warning(): void
    {
        [, , $shipment] = $this->parcel();
        $this->hook('radar.early_fraud_warning.created', ['id' => 'issfr_1', 'payment_intent' => 'pi_1', 'fraud_type' => 'misc'])->assertOk();
        app(PayoutService::class)->releaseDue();
        $this->assertSame([], $this->stripe->sent);

        $this->hook('charge.refunded', ['id' => 'ch_1', 'payment_intent' => 'pi_1', 'refunded' => true])->assertOk();
        $this->assertSame('refunded', $shipment->fresh()->status);
        $this->assertSame('cleared', RiskCase::sole()->status);
    }

    public function test_a_timed_out_transfer_is_never_sent_twice(): void
    {
        [, , $shipment] = $this->parcel();
        $this->stripe->timeout = true;
        app(PayoutService::class)->releaseDue();
        $this->assertNotNull($shipment->fresh()->payout_id);

        $this->stripe->timeout = false;
        $this->stripe->existing = 'tr_made_before_timeout';
        $this->travel(1)->days();
        app(PayoutService::class)->releaseDue();

        $this->assertSame([], $this->stripe->sent);
        $this->assertSame('tr_made_before_timeout', Payout::sole()->stripe_transfer_id);
    }

    public function test_connect_secret_is_accepted_and_bad_signatures_are_not(): void
    {
        $this->hook('payout.failed', ['id' => 'po_1'], 'whsec_connect')->assertOk();
        $this->hook('payout.failed', ['id' => 'po_1'], 'whsec_wrong')->assertStatus(400);
    }

    public function test_unverified_seller_cannot_be_approved(): void
    {
        [$seller] = $this->parcel();
        $text = implode(' | ', SellerController::blockers($seller->load('documents')));
        $this->assertStringContainsString('Stripe has not verified', $text);
        $this->assertStringContainsString('Stripe Identity', $text);

        $seller->update(['stripe_payouts_enabled' => true, 'identity_status' => 'verified']);
        $this->assertStringNotContainsString('Stripe', implode(' | ', SellerController::blockers($seller)));
    }

    public function test_an_old_subscriptions_invoice_in_the_new_api_shape_is_ignored(): void
    {
        [$seller] = $this->parcel();
        $seller->update(['stripe_customer_id' => 'cus_1', 'stripe_subscription_id' => 'sub_new', 'subscription_status' => 'active']);

        $this->hook('invoice.payment_failed', ['id' => 'in_1', 'customer' => 'cus_1', 'parent' => ['subscription_details' => ['subscription' => 'sub_old']]])->assertOk();

        $this->assertSame('active', $seller->fresh()->subscription_status);
    }

    public function test_admin_disputes_page_lists_the_chargeback(): void
    {
        $this->parcel();
        $this->hook('charge.dispute.created', $this->dispute('needs_response'));
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get('/admin/disputes')->assertOk()->assertSee('Submit evidence to bank');
        $this->actingAs($admin)->post('/admin/risk/' . RiskCase::sole()->id, ['action' => 'clear'])->assertSessionHas('error');
        $this->assertSame('open', RiskCase::sole()->status);
    }
}
