<?php

namespace Tests\Feature;

use App\Models\AdminAction;
use App\Models\Category;
use App\Models\Conversation;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Seller;
use App\Models\SellerBlock;
use App\Models\Shipment;
use App\Models\User;
use App\Services\CartService;
use App\Services\ShipmentService;
use App\Support\SpellFix;
use App\Support\StoreSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PhaseFourTest extends TestCase
{
    use RefreshDatabase;

    private Seller $seller;
    private User $buyer;
    private Category $cat;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->seller = Seller::create(['user_id' => User::factory()->create()->id, 'store_name' => 'Oak', 'slug' => 'oak', 'owner_name' => 'O', 'onboarding_step' => 'done', 'status' => 'approved', 'pickup_city' => 'Austin, TX']);
        $this->buyer = User::factory()->create();
        $this->cat = Category::create(['name' => 'Tables', 'is_active' => true]);
    }

    private function product(string $name, array $extra = []): Product
    {
        return Product::create($extra + ['name' => $name, 'slug' => \Illuminate\Support\Str::slug($name), 'category_id' => $this->cat->id, 'seller_id' => $this->seller->id,
            'price' => 100, 'stock' => 5, 'is_active' => true, 'moderation_status' => 'approved']);
    }

    private function order(Product $p): Order
    {
        $order = Order::create(['user_id' => $this->buyer->id, 'name' => 'B', 'email' => $this->buyer->email, 'phone' => '1', 'city' => 'x', 'address' => 'a', 'payment_method' => 'stripe',
            'payment_status' => 'paid', 'subtotal' => 100, 'shipping_cost' => 0, 'total' => 100, 'status' => 'processing', 'shipping' => 'free', 'tracking_number' => 'FRN-' . $p->id]);
        OrderItem::create(['order_id' => $order->id, 'product_id' => $p->id, 'seller_id' => $this->seller->id, 'name' => $p->name, 'price' => 100, 'qty' => 1, 'total' => 100, 'shipping' => 0]);

        return $order;
    }

    public function test_delivery_options_change_the_shipping(): void
    {
        $p = $this->product('Oak bed', ['shipping_cost' => 20, 'shipping_cost_each' => 0, 'white_glove_fee' => 80, 'assembly_fee' => 40, 'local_pickup' => true]);
        $cart = app(CartService::class);
        $cart->add($p, 2);
        $key = array_key_first($cart->items());
        $this->assertSame(20.0, array_values($cart->lineShipping())[0]);

        $cart->setDelivery($key, 'white_glove', true);
        $this->assertSame(20.0 + 160 + 80, array_values($cart->lineShipping())[0]);
        $this->assertSame('White-glove delivery + assembly', CartService::deliveryLabel($p, $cart->items()[$key]));

        $cart->setDelivery($key, 'pickup', true); // no assembly with pickup, no shipping
        $this->assertSame(0.0, array_values($cart->lineShipping())[0]);
        $this->assertSame('Local pickup in Austin, TX', CartService::deliveryLabel($p, $cart->items()[$key]));

        $p->update(['local_pickup' => false]); // option withdrawn: standard shipping, the assembly the buyer chose stays
        $this->assertSame(20.0 + 80, array_values($cart->lineShipping())[0]);
    }

    public function test_blocked_buyer_cannot_buy_offer_or_message(): void
    {
        $p = $this->product('Oak chair', ['accepts_offers' => true]);
        $this->order($p);
        $this->actingAs($this->seller->user)->post(route('seller.settings.block'), ['email' => 'nobody@example.com'])->assertSessionHasErrors('email');
        $this->actingAs($this->seller->user)->post(route('seller.settings.block'), ['email' => $this->buyer->email, 'reason' => 'abuse'])->assertSessionHasNoErrors();
        $this->assertTrue(SellerBlock::blocks($this->seller->id, $this->buyer->id));

        $this->actingAs($this->buyer)->postJson('/cart/add', ['product_id' => $p->id])->assertStatus(422);
        $this->actingAs($this->buyer)->post(route('offers.store'), ['product_id' => $p->uuid, 'amount' => 80, 'qty' => 1])->assertSessionHasErrors('amount');
        $c = Conversation::create(['buyer_id' => $this->buyer->id, 'seller_id' => $this->seller->id]);
        $this->assertSame(SellerBlock::MESSAGE, app(\App\Services\MessageService::class)->send($c, 'buyer', $this->buyer, 'hi'));

        $block = SellerBlock::first();
        $this->actingAs($this->seller->user)->delete(route('seller.settings.unblock', $block))->assertRedirect();
        $this->assertFalse(SellerBlock::blocks($this->seller->id, $this->buyer->id));
    }

    public function test_seller_settings_save_replies_emails_and_pickup(): void
    {
        $this->actingAs($this->seller->user)->post(route('seller.settings.replies'), ['replies' => [['title' => 'Ship', 'text' => 'Ships in 2 days'], ['title' => '', 'text' => '']]])->assertRedirect();
        $this->assertSame([['title' => 'Ship', 'text' => 'Ships in 2 days']], $this->seller->fresh()->saved_replies);

        $this->assertTrue($this->seller->wantsEmail('messages')); // on until switched off
        $this->seller->update(['email_prefs' => ['messages' => false, 'low_stock' => true]]);
        $this->assertFalse($this->seller->fresh()->wantsEmail('messages'));
        $this->assertTrue($this->seller->fresh()->wantsEmail('unsold'));
    }

    public function test_did_you_mean_fixes_typos(): void
    {
        $vocab = ['sofa', 'leather', 'dining', 'table'];
        $this->assertSame('leather sofa', SpellFix::correct('lether sofs', $vocab));
        $this->assertNull(SpellFix::correct('dining table', $vocab)); // already right
        $this->assertNull(SpellFix::correct('zzzzzzz', $vocab));     // too far from anything

        $this->product('Walnut dining table');
        cache()->forget('search_vocabulary');
        $this->get('/search?q=walnot')->assertRedirect(route('search', ['q' => 'walnut', 'was' => 'walnot']));
        $this->get('/search?q=walnot&exact=1')->assertOk();
    }

    public function test_banned_customer_is_signed_out_and_cannot_sign_in(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->post(route('admin.customers.ban', $this->buyer), ['action' => 'ban'])->assertSessionHasErrors('reason');
        $this->actingAs($admin)->post(route('admin.customers.ban', $this->buyer), ['action' => 'ban', 'reason' => 'fraud'])->assertRedirect();
        $this->assertNotNull($this->buyer->fresh()->banned_at);
        $this->assertTrue(AdminAction::where('action', 'customer.ban')->where('subject_id', $this->buyer->id)->exists());

        $this->actingAs($this->buyer->fresh())->get('/my-account')->assertRedirect(route('login'));
        $this->assertGuest();
        $this->post('/login', ['email' => $this->buyer->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->actingAs($admin)->get(route('admin.audit'))->assertOk()->assertSee('fraud');
    }

    public function test_bulk_moderation_approves_and_logs(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $a = $this->product('Pending one', ['moderation_status' => 'pending']);
        $b = $this->product('Pending two', ['moderation_status' => 'pending']);
        $this->actingAs($admin)->post(route('admin.moderation.bulk'), ['ids' => [$a->id, $b->id], 'action' => 'remove'])->assertSessionHasErrors('note');
        $this->actingAs($admin)->post(route('admin.moderation.bulk'), ['ids' => [$a->id, $b->id], 'action' => 'approve'])->assertSessionHas('success', '2 listings approved.');
        $this->assertSame(['approved', 'approved'], [$a->fresh()->moderation_status, $b->fresh()->moderation_status]);
        $this->assertSame(2, AdminAction::where('action', 'listing.approve')->count());
    }

    public function test_admin_commission_rate_applies_to_new_orders(): void
    {
        StoreSettings::put('commission_percent', '10');
        $order = $this->order($this->product('Desk'));
        app(ShipmentService::class)->createForOrder($order);
        $this->assertEquals(10.0, (float) Shipment::where('order_id', $order->id)->value('fee'));
    }

    public function test_customer_exports_and_deletes_account(): void
    {
        $this->actingAs($this->buyer)->get(route('account.export'))->assertOk()->assertHeader('content-type', 'application/json');

        $this->actingAs($this->buyer)->post(route('account.delete'), ['confirm' => 'delete', 'current_password' => 'password'])->assertSessionHasErrors('confirm');
        $this->actingAs($this->buyer)->post(route('account.delete'), ['confirm' => 'DELETE', 'current_password' => 'wrong'])->assertSessionHasErrors('current_password');
        $email = $this->buyer->email;
        $this->actingAs($this->buyer)->post(route('account.delete'), ['confirm' => 'DELETE', 'current_password' => 'password'])->assertRedirect('/');
        $this->assertGuest();
        $this->assertFalse(User::where('email', $email)->exists());
        $this->assertNotNull($this->buyer->fresh()->banned_at);
    }

    public function test_google_login_hidden_without_keys(): void
    {
        config(['services.google.client_id' => null]);
        $this->get('/login')->assertDontSee('Continue with Google');
        $this->get('/auth/google')->assertNotFound();
        config(['services.google.client_id' => 'x']);
        $this->get('/auth/google')->assertRedirectContains('accounts.google.com');
    }
}
