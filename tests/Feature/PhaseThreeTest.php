<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Dispute;
use App\Models\Offer;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Seller;
use App\Models\SellerMember;
use App\Models\Shipment;
use App\Models\ShoppingList;
use App\Models\User;
use App\Services\AuctionService;
use App\Services\CartService;
use App\Services\ShipmentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PhaseThreeTest extends TestCase
{
    use RefreshDatabase;

    private Seller $seller;
    private User $buyer;
    private Category $cat;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->seller = Seller::create(['user_id' => User::factory()->create()->id, 'store_name' => 'Oak', 'slug' => 'oak', 'owner_name' => 'O', 'onboarding_step' => 'done', 'status' => 'approved']);
        $this->buyer = User::factory()->create();
        $this->cat = Category::create(['name' => 'Tables', 'is_active' => true]);
    }

    private function product(string $name, array $extra = []): Product
    {
        return Product::create($extra + ['name' => $name, 'slug' => \Illuminate\Support\Str::slug($name), 'category_id' => $this->cat->id, 'seller_id' => $this->seller->id,
            'price' => 100, 'stock' => 5, 'is_active' => true, 'moderation_status' => 'approved']);
    }

    public function test_seller_shipping_is_charged_and_paid_to_the_seller(): void
    {
        $p = $this->product('Oak table', ['shipping_cost' => 10, 'shipping_cost_each' => 4]);
        $this->assertSame(18.0, $p->shippingFor(3));
        $cart = app(CartService::class);
        $cart->add($p, 3);
        $this->assertSame(18.0, $cart->sellerShipping());

        $this->seller->update(['free_shipping_over' => 250]); // 3 x $100 qualifies
        $this->assertSame(0.0, $cart->sellerShipping());

        // Payout includes the shipping the buyer paid on the line.
        $order = Order::create(['user_id' => $this->buyer->id, 'name' => 'B', 'email' => $this->buyer->email, 'phone' => '1', 'city' => 'x', 'address' => 'a', 'payment_method' => 'stripe',
            'payment_status' => 'paid', 'subtotal' => 100, 'shipping_cost' => 10, 'total' => 110, 'status' => 'processing', 'shipping' => 'free', 'tracking_number' => 'FRN-1']);
        OrderItem::create(['order_id' => $order->id, 'product_id' => $p->id, 'seller_id' => $this->seller->id, 'name' => 'Oak table', 'price' => 100, 'qty' => 1, 'total' => 100, 'shipping' => 10]);
        app(ShipmentService::class)->createForOrder($order);
        $this->assertSame('110.00', Shipment::sole()->gross);
    }

    public function test_personalization_is_required_and_kept_per_line(): void
    {
        $p = $this->product('Mug', ['personalization_prompt' => 'Name to print', 'personalization_required' => true]);
        $this->post(route('cart.add'), ['product_id' => $p->uuid ?? $p->id])->assertSessionHasErrors('personalization');
        $this->post(route('cart.add'), ['product_id' => $p->uuid ?? $p->id, 'personalization' => 'Ali']);
        $this->post(route('cart.add'), ['product_id' => $p->uuid ?? $p->id, 'personalization' => 'Sara']);
        $this->assertEqualsCanonicalizing(['Ali', 'Sara'], array_column(app(CartService::class)->items(), 'personalization'));
    }

    public function test_proxy_bidding_reserve_and_winner_checkout(): void
    {
        $p = $this->product('Old clock', ['listing_type' => 'auction', 'start_price' => 20, 'price' => 20, 'stock' => 1, 'reserve_price' => 40, 'auction_ends_at' => now()->addDay()]);
        $rival = User::factory()->create();
        $auctions = app(AuctionService::class);

        $this->assertTrue($auctions->bid($p, $this->buyer, 50));
        $this->assertSame([20.0, $this->buyer->id, 1], AuctionService::state($p));
        $this->assertIsString($auctions->bid($p, $rival, 30)); // outbid by the proxy
        $this->assertSame(32.5, AuctionService::state($p)[0]); // 30 + 2.50 increment
        $this->assertIsString($auctions->bid($p, $this->seller->user, 100)); // own listing
        $this->post(route('cart.add'), ['product_id' => $p->uuid ?? $p->id])->assertSessionHas('error');

        $this->assertTrue($auctions->bid($p, $rival, 60));
        $this->assertSame([52.5, $rival->id], array_slice(AuctionService::state($p), 0, 2));

        $p->update(['auction_ends_at' => now()->subMinute()]);
        $this->assertSame(1, $auctions->closeEnded());
        $offer = Offer::sole();
        $this->assertSame([$rival->id, 52.5, 'accepted'], [$offer->buyer_id, $offer->agreedPrice(), $offer->state()]);
        $this->assertIsString($auctions->bid($p->fresh(), $this->buyer, 200)); // ended

        $this->actingAs($rival)->get(route('product-details', $p->slug))->assertOk()->assertSee('This auction has ended');
    }

    public function test_late_bid_extends_the_auction(): void
    {
        $p = $this->product('Clock', ['listing_type' => 'auction', 'start_price' => 10, 'price' => 10, 'stock' => 1, 'auction_ends_at' => now()->addMinute()]);
        $this->assertTrue(app(AuctionService::class)->bid($p, $this->buyer, 20));
        $this->assertTrue($p->fresh()->auction_ends_at->gte(now()->addMinutes(AuctionService::EXTEND_MINUTES - 1)));

        $far = $this->product('Desk', ['listing_type' => 'auction', 'start_price' => 10, 'price' => 10, 'stock' => 1, 'auction_ends_at' => now()->addDay()]);
        app(AuctionService::class)->bid($far, $this->buyer, 20);
        $this->assertTrue($far->fresh()->auction_ends_at->gt(now()->addHours(23))); // untouched
    }

    public function test_second_chance_offer_goes_down_the_bidders(): void
    {
        $p = $this->product('Clock', ['listing_type' => 'auction', 'start_price' => 10, 'price' => 10, 'stock' => 1, 'reserve_price' => 100, 'auction_ends_at' => now()->addDay()]);
        $rival = User::factory()->create();
        $auctions = app(AuctionService::class);
        $auctions->bid($p, $this->buyer, 60);
        $auctions->bid($p, $rival, 40);
        $this->assertIsString(AuctionService::secondChance($p)); // still running
        $p->update(['auction_ends_at' => now()->subMinute()]);
        $auctions->closeEnded(); // reserve not met: no sale
        $this->assertFalse($p->fresh()->is_active);

        $seller = $this->seller->user;
        $this->actingAs($seller)->get(route('seller.products.index', ['status' => 'unsold']))->assertSee('Second chance offer · $60.00');
        $this->actingAs($seller)->post(route('seller.products.second-chance', $p))->assertSessionHas('status');
        $first = Offer::sole();
        $this->assertSame([$this->buyer->id, 60.0, true], [$first->buyer_id, $first->agreedPrice(), $p->fresh()->is_active]);
        $this->actingAs($seller)->post(route('seller.products.second-chance', $p))->assertSessionHas('error'); // first bidder still has time

        $first->update(['expires_at' => now()->subMinute()]); // never paid
        $this->actingAs($seller)->post(route('seller.products.second-chance', $p))->assertSessionHas('status');
        $this->assertSame([$rival->id, 40.0], [Offer::latest('id')->first()->buyer_id, Offer::latest('id')->first()->agreedPrice()]);

        // The offer holder can check out; someone else still cannot add the auction to the cart.
        $this->actingAs($rival)->post(route('offers.buy', Offer::latest('id')->first()))->assertRedirect(route('cart'));
        $this->assertCount(1, app(CartService::class)->items());
        Offer::latest('id')->first()->update(['expires_at' => now()->subMinute()]);
        $this->assertIsString(AuctionService::secondChance($p->fresh())); // nobody left
    }

    public function test_auction_below_reserve_does_not_sell(): void
    {
        $p = $this->product('Vase', ['listing_type' => 'auction', 'start_price' => 10, 'price' => 10, 'stock' => 1, 'reserve_price' => 500, 'auction_ends_at' => now()->addDay()]);
        app(AuctionService::class)->bid($p, $this->buyer, 50);
        $p->update(['auction_ends_at' => now()->subMinute()]);
        app(AuctionService::class)->closeEnded();
        $this->assertSame(0, Offer::count());
        $this->assertFalse($p->fresh()->is_active);
    }

    public function test_return_accept_ship_back_then_refund(): void
    {
        $order = Order::create(['user_id' => $this->buyer->id, 'name' => 'B', 'email' => $this->buyer->email, 'phone' => '1', 'city' => 'x', 'address' => 'a', 'payment_method' => 'cod',
            'payment_status' => 'paid', 'subtotal' => 100, 'shipping_cost' => 0, 'total' => 100, 'status' => 'shipped', 'shipping' => 'free', 'tracking_number' => 'FRN-9']);
        $s = Shipment::create(['order_id' => $order->id, 'seller_id' => $this->seller->id, 'status' => 'delivered', 'gross' => 100, 'fee' => 5, 'net' => 95]);
        OrderItem::create(['order_id' => $order->id, 'product_id' => $this->product('Lamp')->id, 'seller_id' => $this->seller->id, 'name' => 'Lamp', 'price' => 100, 'qty' => 1, 'total' => 100]);
        $claim = Dispute::create(['order_id' => $order->id, 'seller_id' => $this->seller->id, 'user_id' => $this->buyer->id, 'email' => $this->buyer->email, 'reason' => 'changed_mind', 'details' => 'x', 'amount' => 100, 'status' => 'open']);

        $this->actingAs($this->buyer)->post(route('account.return.shipped', $claim), ['tracking' => '1Z99'])->assertNotFound(); // not accepted yet
        $this->actingAs($this->seller->user)->post(route('seller.orders.return.accept', $s))->assertSessionHas('status');
        $this->assertSame('awaiting_return', $claim->fresh()->return_status);
        $this->actingAs($this->buyer)->get('/my-account/orders')->assertSee('Return accepted');
        $this->actingAs($this->buyer)->post(route('account.return.shipped', $claim), ['tracking' => '1z99'])->assertRedirect();
        $this->assertSame(['shipped_back', '1Z99'], [$claim->fresh()->return_status, $claim->fresh()->return_tracking]);
        $this->actingAs($this->seller->user)->get(route('seller.orders'))->assertOk();
    }

    public function test_buyer_has_48_hours_after_delivery_to_claim(): void
    {
        $order = Order::create(['user_id' => $this->buyer->id, 'name' => 'B', 'email' => $this->buyer->email, 'phone' => '1', 'city' => 'x', 'address' => 'a', 'payment_method' => 'cod',
            'payment_status' => 'paid', 'subtotal' => 100, 'shipping_cost' => 0, 'total' => 100, 'status' => 'shipped', 'shipping' => 'free', 'tracking_number' => 'FRN-48']);
        OrderItem::create(['order_id' => $order->id, 'product_id' => $this->product('Desk')->id, 'seller_id' => $this->seller->id, 'name' => 'Desk', 'price' => 100, 'qty' => 1, 'total' => 100]);
        $s = Shipment::create(['order_id' => $order->id, 'seller_id' => $this->seller->id, 'status' => 'shipped', 'gross' => 100, 'fee' => 5, 'net' => 95]);
        $claim = fn () => $this->post(route('claim.store', 'FRN-48'), ['seller_id' => $this->seller->uuid, 'email' => $this->buyer->email, 'reason' => 'not_received', 'details' => 'Never got the parcel']);

        $this->actingAs($this->seller->user)->post(route('seller.orders.delivered', $s))->assertSessionHas('status');
        $s->refresh();
        $this->assertSame('delivered', $s->status);
        $this->assertTrue($s->release_at->gte(now()->addHours(47))); // no payout before the buyer's window ends
        $this->actingAs($this->buyer)->get('/my-account/orders')->assertSee('Yes, I received it');

        // Within 48 hours a claim opens; after 48 hours it is refused.
        $claim()->assertSessionHas('success');
        Dispute::query()->delete();
        $this->travel(49)->hours();
        $claim()->assertSessionHas('error');
        $this->assertSame(0, Dispute::count());

        // Confirming closes the window early.
        $this->travelBack();
        $s->update(['delivered_at' => now(), 'received_at' => null]);
        $this->actingAs($this->buyer)->post(route('account.received', $s))->assertSessionHas('success');
        $this->assertNotNull($s->fresh()->received_at);
        $claim()->assertSessionHas('error');
    }

    public function test_registry_purchases_are_counted(): void
    {
        $p = $this->product('Oak table');
        $this->actingAs($this->buyer)->post(route('lists.store'), ['name' => 'Our wedding', 'type' => 'registry', 'product' => $p->uuid ?? $p->id]);
        $list = ShoppingList::sole();
        $this->assertTrue($list->is_public);
        $this->get($list->url())->assertOk()->assertSee('Buy as a gift');

        $guest = User::factory()->create();
        $this->actingAs($guest)->post(route('cart.add'), ['product_id' => $p->uuid ?? $p->id, 'list' => $list->uuid]);
        $this->assertSame($list->id, array_values(app(CartService::class)->items())[0]['list_id']);

        $order = Order::create(['user_id' => $guest->id, 'name' => 'G', 'email' => $guest->email, 'phone' => '1', 'city' => 'x', 'address' => 'a', 'payment_method' => 'stripe',
            'payment_status' => 'paid', 'subtotal' => 100, 'shipping_cost' => 0, 'total' => 100, 'status' => 'processing', 'shipping' => 'free', 'tracking_number' => 'FRN-5']);
        OrderItem::create(['order_id' => $order->id, 'product_id' => $p->id, 'seller_id' => $this->seller->id, 'name' => 'Oak table', 'price' => 100, 'qty' => 1, 'total' => 100, 'shopping_list_id' => $list->id]);
        $this->get($list->url())->assertSee('All bought');

        // Private lists stay private; other people cannot edit.
        $this->actingAs($this->buyer)->post(route('lists.store'), ['name' => 'Ideas']);
        $private = ShoppingList::where('name', 'Ideas')->sole();
        auth()->logout();
        $this->get($private->url())->assertNotFound();
        $this->actingAs($guest)->delete(route('lists.destroy', $private))->assertNotFound();
        $this->actingAs($this->buyer)->get('/my-account/lists')->assertSee('Our wedding');
    }

    public function test_fixes_round(): void
    {
        // Cart page counts seller shipping.
        $p = $this->product('Lamp', ['shipping_cost' => 12]);
        app(CartService::class)->add($p, 1);
        $this->get(route('cart'))->assertSee('$12.00');

        // Bulk set price scales option prices by the same ratio.
        $v = $p->variants()->create(['type' => 'size', 'value' => 'Large', 'price' => 120, 'stock' => 3]);
        $this->actingAs($this->seller->user)->post(route('seller.products.bulk'), ['ids' => [$p->id], 'action' => 'price_set', 'value' => 50]);
        $this->assertSame(['50.00', '60.00'], [$p->fresh()->price, $v->fresh()->price]);

        // Auction extensions stop at the cap.
        $a = $this->product('Clock', ['listing_type' => 'auction', 'start_price' => 10, 'price' => 10, 'stock' => 1, 'auction_ends_at' => now()->addMinute(), 'auction_extensions' => AuctionService::MAX_EXTENSIONS]);
        app(AuctionService::class)->bid($a, $this->buyer, 20);
        $this->assertTrue($a->fresh()->auction_ends_at->lt(now()->addMinutes(2)));

        // Staff see Seller Center in the header.
        $staff = User::factory()->create();
        SellerMember::create(['seller_id' => $this->seller->id, 'user_id' => $staff->id, 'role' => 'orders']);
        $this->actingAs($staff)->get('/')->assertSee('Seller Center');
    }

    public function test_stalled_return_is_refunded_automatically(): void
    {
        $this->mock(\App\Services\StripeTransfers::class, fn ($m) => $m->shouldReceive('refund')->once()->andReturn('re_1'));
        $order = Order::create(['user_id' => $this->buyer->id, 'name' => 'B', 'email' => $this->buyer->email, 'phone' => '1', 'city' => 'x', 'address' => 'a', 'payment_method' => 'stripe',
            'stripe_payment_intent' => 'pi_1', 'payment_status' => 'paid', 'subtotal' => 100, 'shipping_cost' => 0, 'total' => 100, 'status' => 'shipped', 'shipping' => 'free', 'tracking_number' => 'FRN-8']);
        $s = Shipment::create(['order_id' => $order->id, 'seller_id' => $this->seller->id, 'status' => 'delivered', 'gross' => 100, 'fee' => 5, 'net' => 95]);
        $d = Dispute::create(['order_id' => $order->id, 'seller_id' => $this->seller->id, 'user_id' => $this->buyer->id, 'email' => $this->buyer->email, 'reason' => 'changed_mind',
            'details' => 'x', 'amount' => 100, 'status' => 'open', 'return_status' => 'shipped_back', 'returned_at' => now()->subDays(3)]);
        $svc = app(\App\Services\DisputeService::class);
        $this->assertSame(0, $svc->autoRefundReturns()); // seller still has time
        $d->update(['returned_at' => now()->subDays(\App\Services\DisputeService::RETURN_AUTO_REFUND_DAYS + 1)]);
        $this->assertSame(1, $svc->autoRefundReturns());
        $this->assertSame(['refunded', 'refunded'], [$d->fresh()->status, $s->fresh()->status]);
    }

    public function test_registry_gift_ships_to_owner_privately(): void
    {
        $p = $this->product('Oak table');
        $addr = $this->buyer->addresses()->create(['label' => 'Home', 'name' => 'Ayesha Khan', 'phone' => '5550001', 'address' => '12 Secret Lane', 'city' => 'Austin', 'state' => 'TX', 'zip' => '73301']);
        $list = $this->buyer->shoppingLists()->create(['name' => 'Wedding', 'type' => 'registry', 'is_public' => true]);
        $list->items()->create(['product_id' => $p->id]);
        $this->actingAs($this->buyer)->patch(route('lists.update', $list), ['address_id' => $addr->id]);
        $this->assertSame($addr->id, $list->fresh()->address_id);

        $guest = User::factory()->create();
        $this->actingAs($guest)->post(route('cart.add'), ['product_id' => $p->uuid ?? $p->id, 'list' => $list->uuid]);
        $this->actingAs($guest)->get(route('checkout'))->assertSee(\Illuminate\Support\Str::before($this->buyer->name, ' '))->assertSee('registry address')->assertDontSee('12 Secret Lane');
        $this->actingAs($guest)->post(route('checkout.store'), ['name' => 'Guest', 'email' => $guest->email, 'phone' => '5551234', 'payment_method' => 'stripe', 'shipping' => 'free', 'agree' => 1,
            'ship_to_registry' => 1, 'country' => 'US']);
        $order = Order::latest('id')->first();
        $this->assertNotNull($order);
        $this->assertSame(['12 Secret Lane', 'Austin', 'TX', '73301', $list->id], [$order->address, $order->city, $order->state, $order->zip, $order->registry_id]);
        $this->assertStringNotContainsString('12 Secret Lane', (new \App\Mail\OrderConfirmationMail($order->load('items')))->render());

        // Another user's address cannot be attached.
        $other = User::factory()->create()->addresses()->create(['label' => 'Home', 'name' => 'X', 'address' => 'Y', 'city' => 'Z', 'state' => 'TX', 'zip' => '73301']);
        $this->actingAs($this->buyer)->patch(route('lists.update', $list), ['address_id' => $other->id])->assertSessionHasErrors('address_id');
    }

    public function test_staff_roles(): void
    {
        $staff = User::factory()->create();
        $this->actingAs($this->seller->user)->post(route('seller.team.store'), ['email' => $staff->email, 'role' => 'orders'])->assertSessionHas('status');
        $this->assertSame('orders', SellerMember::sole()->role);

        $this->actingAs($staff)->get(route('seller.orders'))->assertOk();
        $this->actingAs($staff)->get(route('seller.products.index'))->assertForbidden();
        $this->actingAs($staff)->get(route('seller.payouts'))->assertForbidden();
        $this->actingAs($staff)->get(route('seller.team'))->assertForbidden();

        SellerMember::sole()->update(['role' => 'listings']);
        $this->actingAs($staff)->get(route('seller.products.index'))->assertOk();
        $this->actingAs($staff)->get(route('seller.products.create'))->assertOk()->assertSee('Auction');

        // A store owner cannot be added to someone else's team.
        $this->actingAs($this->seller->user)->post(route('seller.team.store'), ['email' => $this->seller->user->email, 'role' => 'orders'])->assertSessionHasErrors('email');
    }

    public function test_gift_order_shows_to_seller(): void
    {
        $order = Order::create(['user_id' => $this->buyer->id, 'name' => 'B', 'email' => $this->buyer->email, 'phone' => '1', 'city' => 'x', 'address' => 'a', 'payment_method' => 'stripe',
            'payment_status' => 'paid', 'subtotal' => 100, 'shipping_cost' => 0, 'total' => 100, 'status' => 'processing', 'shipping' => 'free', 'tracking_number' => 'FRN-3',
            'is_gift' => true, 'gift_message' => 'Happy birthday Mom']);
        $p = $this->product('Mug');
        OrderItem::create(['order_id' => $order->id, 'product_id' => $p->id, 'seller_id' => $this->seller->id, 'name' => 'Mug', 'price' => 100, 'qty' => 1, 'total' => 100, 'personalization' => 'MOM']);
        app(ShipmentService::class)->createForOrder($order);
        $html = $this->actingAs($this->seller->user)->get(route('seller.orders'))->getContent();
        $this->assertStringContainsString('Happy birthday Mom', $html);
        $this->assertStringContainsString('Personalization: MOM', $html);
    }
}
