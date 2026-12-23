<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Offer;
use App\Models\Order;
use App\Models\Product;
use App\Models\Seller;
use App\Models\Shipment;
use App\Models\User;
use App\Services\CartService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SellerToolsTest extends TestCase
{
    use RefreshDatabase;

    private Seller $seller;
    private Category $leaf;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seller = Seller::create(['user_id' => User::factory()->create()->id, 'store_name' => 'Oak', 'slug' => 'oak', 'owner_name' => 'O',
            'onboarding_step' => 'done', 'status' => 'approved', 'address' => '1 Main St', 'city' => 'Austin', 'state' => 'TX', 'zip' => '73301']);
        $top = Category::create(['name' => 'Workshop', 'is_active' => true, 'specifics' => ['Material', 'Room']]);
        $this->leaf = Category::create(['name' => 'Tables', 'parent_id' => $top->id, 'is_active' => true]);
    }

    private function product(array $extra = []): Product
    {
        return Product::create($extra + ['name' => 'Oak table', 'slug' => 'oak-table-' . uniqid(), 'description' => 'A solid oak table for six people.', 'category_id' => $this->leaf->id, 'seller_id' => $this->seller->id,
            'price' => 100, 'stock' => 5, 'is_active' => true, 'moderation_status' => 'approved', 'accepts_offers' => true]);
    }

    public function test_offer_counter_accept_and_cart_price(): void
    {
        $p = $this->product(['auto_decline_below' => 50]);
        $buyer = User::factory()->create();

        // Below the auto-decline floor: declined at once.
        $this->actingAs($buyer)->post(route('offers.store'), ['product_id' => $p->uuid, 'amount' => 40])->assertSessionHasNoErrors();
        $this->assertSame('declined', Offer::latest('id')->first()->status);
        // At or above the price is refused.
        $this->actingAs($buyer)->post(route('offers.store'), ['product_id' => $p->uuid, 'amount' => 100])->assertSessionHasErrors('amount');

        $this->actingAs($buyer)->post(route('offers.store'), ['product_id' => $p->uuid, 'amount' => 70, 'qty' => 2]);
        $offer = Offer::where('status', 'pending')->sole();

        // The seller counters at 85; the buyer accepts and buys at 85.
        $this->actingAs($this->seller->user)->post(route('seller.offers.answer', $offer), ['action' => 'counter', 'counter_amount' => 85])->assertSessionHasNoErrors();
        $this->actingAs($buyer)->post(route('offers.respond', $offer), ['action' => 'accept']);
        $this->assertSame('accepted', $offer->fresh()->state());

        $this->actingAs($buyer)->post(route('offers.buy', $offer))->assertRedirect(route('cart'));
        $line = collect(app(CartService::class)->items())->firstWhere('offer_id', $offer->id);
        $this->assertSame([85.0, 2], [(float) $line['price'], $line['qty']]);

        // Another user cannot buy this offer, and an expired offer leaves the cart.
        $this->actingAs(User::factory()->create())->post(route('offers.buy', $offer))->assertNotFound();
        $offer->update(['expires_at' => now()->subMinute()]);
        $this->actingAs($buyer);
        $this->assertNull(collect(app(CartService::class)->items())->firstWhere('offer_id', $offer->id));
    }

    public function test_vacation_hides_listings_until_the_end_date(): void
    {
        $p = $this->product();
        $this->actingAs($this->seller->user)->post(route('seller.settings.vacation'), ['vacation_mode' => 1, 'vacation_until' => today()->addDays(3)->toDateString()]);
        $this->assertFalse(Product::visible()->whereKey($p->id)->exists());

        $this->seller->update(['vacation_until' => today()->subDay()]);
        $this->assertTrue(Product::visible()->whereKey($p->id)->exists());
    }

    public function test_auction_listing_from_the_form(): void
    {
        $form = ['name' => 'Brass lamp', 'category_id' => $this->leaf->id, 'listing_type' => 'auction', 'start_price' => 15, 'reserve_price' => 40, 'auction_days' => '3',
            'shipping_cost' => 8, 'personalization_prompt' => 'Engraving', 'condition' => 'used', 'draft' => 1];
        $this->actingAs($this->seller->user)->post(route('seller.products.store'), $form)->assertSessionHasNoErrors();
        $p = \App\Models\Product::where('name', 'Brass lamp')->sole();
        $this->assertSame(['auction', '15.00', 1, false, '8.00'], [$p->listing_type, $p->price, (int) $p->stock, $p->accepts_offers, $p->shipping_cost]);
        $this->assertTrue($p->auction_ends_at->between(now()->addDays(3)->subMinute(), now()->addDays(3)->addMinute()));
        $this->actingAs($this->seller->user)->post(route('seller.products.store'), ['listing_type' => 'auction', 'start_price' => 50, 'reserve_price' => 20] + $form)->assertSessionHasErrors('reserve_price');
    }

    public function test_draft_without_photo_then_specifics_condition_and_policy(): void
    {
        $policy = $this->seller->policies()->create(['type' => 'return', 'name' => '60 days', 'accepts_returns' => true, 'return_window_days' => 60, 'return_shipping_payer' => 'seller']);
        $form = ['name' => 'Walnut desk', 'description' => 'A walnut desk with two drawers.', 'category_id' => $this->leaf->id, 'price' => 300, 'stock' => 2, 'condition' => 'used',
            'specifics' => ['Material' => 'Walnut', 'Room' => ''], 'custom_specs' => [['label' => 'Assembly', 'value' => 'No']], 'return_policy_id' => $policy->id];

        $this->actingAs($this->seller->user)->post(route('seller.products.store'), $form + ['draft' => 1])->assertSessionHasNoErrors();
        $p = Product::where('name', 'Walnut desk')->sole();
        $this->assertSame(['draft', false, 'used'], [$p->moderation_status, $p->is_active, $p->condition]);
        $this->assertSame([['label' => 'Material', 'value' => 'Walnut'], ['label' => 'Assembly', 'value' => 'No']], $p->specifications);
        $this->assertSame($policy->id, $p->return_policy_id);

        // Publishing needs the photo; with it the draft goes live at once.
        $this->actingAs($this->seller->user)->put(route('seller.products.update', $p), $form)->assertSessionHasErrors('image');
        $this->actingAs($this->seller->user)->put(route('seller.products.update', $p), $form + ['image' => UploadedFile::fake()->image('d.jpg', 800, 800), 'is_active' => 1])->assertSessionHasNoErrors();
        $this->assertSame('approved', $p->fresh()->moderation_status);

        // A listing we removed goes back to our team when edited, never straight live.
        $p->update(['moderation_status' => 'removed']);
        $this->actingAs($this->seller->user)->put(route('seller.products.update', $p), ['name' => 'Walnut desk v2'] + $form)->assertSessionHasNoErrors();
        $this->assertSame('pending', $p->fresh()->moderation_status);

        // Wording on the prohibited list waits for a human.
        $hit = (new \ReflectionClass(\App\Services\ListingScreen::class))->getConstant('TERMS')[0];
        $this->actingAs($this->seller->user)->post(route('seller.products.store'), ['name' => "Desk with {$hit}", 'image' => UploadedFile::fake()->image('e.jpg', 800, 800)] + $form);
        $this->assertSame('flagged', \App\Models\Product::where('name', "Desk with {$hit}")->value('moderation_status'));

        // Another seller's policy is refused.
        $other = Seller::create(['user_id' => User::factory()->create()->id, 'store_name' => 'X', 'slug' => 'x', 'owner_name' => 'X', 'onboarding_step' => 'done', 'status' => 'approved']);
        $theirs = $other->policies()->create(['type' => 'return', 'name' => 'Theirs', 'accepts_returns' => false]);
        $this->actingAs($this->seller->user)->put(route('seller.products.update', $p), ['return_policy_id' => $theirs->id] + $form)->assertSessionHasErrors('return_policy_id');
    }

    public function test_relist_a_sold_out_listing(): void
    {
        $p = $this->product(['stock' => 0, 'is_active' => false]);
        $this->actingAs($this->seller->user)->get(route('seller.products.index', ['status' => 'unsold']))->assertSee('Oak table');
        $this->actingAs($this->seller->user)->post(route('seller.products.relist', $p))->assertSessionHasErrors('stock');
        $this->actingAs($this->seller->user)->post(route('seller.products.relist', $p), ['stock' => 4]);
        $this->assertSame([true, 4], [$p->fresh()->is_active, $p->fresh()->stock]);
    }

    public function test_csv_import_with_the_sellers_own_columns(): void
    {
        $csv = "Item Name,Cost,Qty,Kind,Wood,Picture\n"
            . "Pine bench,120,3,Workshop > Tables,Pine,\n"
            . "Bad row,abc,1,Tables,Oak,\n"
            . "Lamp,40,2,Nowhere,Brass,http://127.0.0.1/x.jpg\n";
        $file = UploadedFile::fake()->createWithContent('mine.csv', $csv);

        $this->actingAs($this->seller->user)->post(route('seller.products.import.upload'), ['file' => $file])->assertOk()->assertSee('Match your columns');
        $this->actingAs($this->seller->user)->post(route('seller.products.import.run'), [
            'map' => ['name' => 0, 'price' => 1, 'stock' => 2, 'category' => 3, 'image' => 5],
            'specific_cols' => [4], 'default_condition' => 'new', 'mode' => 'review',
        ])->assertOk()->assertSee('3. Done');

        $bench = Product::where('name', 'Pine bench')->sole();
        $this->assertSame(['draft', $this->leaf->id], [$bench->moderation_status, $bench->category_id]); // no photo: draft
        $this->assertSame([['label' => 'Wood', 'value' => 'Pine']], $bench->specifications);
        $this->assertFalse(Product::where('name', 'Bad row')->exists());
        $this->assertFalse(Product::where('name', 'Lamp')->exists()); // unknown category
    }

    public function test_buying_a_label_takes_its_cost_from_earnings_and_ships(): void
    {
        config(['services.shippo.token' => 'shippo_test_x']);
        Http::fake([
            'api.goshippo.com/shipments/' => Http::response(['rates' => [['object_id' => 'r1', 'provider' => 'USPS', 'servicelevel' => ['name' => 'Ground'], 'amount' => '7.50', 'estimated_days' => 3]]]),
            'api.goshippo.com/rates/r1' => Http::response(['provider' => 'USPS', 'amount' => '7.50', 'currency' => 'USD']),
            'api.goshippo.com/transactions/' => Http::response(['status' => 'SUCCESS', 'label_url' => 'https://labels.example/l.pdf', 'tracking_number' => '9400100000000000000000']),
        ]);
        $order = Order::create(['name' => 'B', 'email' => 'b@example.com', 'phone' => '1', 'city' => 'Dallas', 'state' => 'TX', 'zip' => '75001', 'address' => '2 Elm', 'payment_method' => 'stripe',
            'payment_status' => 'paid', 'subtotal' => 100, 'shipping_cost' => 0, 'total' => 100, 'status' => 'processing', 'shipping' => 'free', 'tracking_number' => 'FRN-9']);
        $s = Shipment::create(['order_id' => $order->id, 'seller_id' => $this->seller->id, 'status' => 'pending', 'gross' => 100, 'fee' => 5, 'net' => 95]);

        $this->actingAs($this->seller->user)->post(route('seller.orders.label.rates', $s), ['weight' => 2, 'length' => 10, 'width' => 8, 'height' => 4])->assertSee('Buy $7.50');
        $this->actingAs($this->seller->user)->post(route('seller.orders.label.buy', $s), ['rate' => 'r1']);

        $s->refresh();
        $this->assertSame(['shipped', '87.50', '7.50', 'https://labels.example/l.pdf'], [$s->status, $s->net, $s->label_cost, $s->label_url]);
    }

    public function test_new_pages_render(): void
    {
        $p = $this->product();
        $u = $this->seller->user;
        foreach (['seller.offers', 'seller.policies', 'seller.products.import', 'seller.settings', 'seller.products.create'] as $r) {
            $this->actingAs($u)->get(route($r))->assertOk();
        }
        $this->actingAs($u)->get(route('seller.products.edit', $p))->assertOk()->assertSee('Item specifics')->assertSee('Material');
        $this->actingAs(User::factory()->create())->get(route('product-details', $p->slug))->assertOk()->assertSee('Make offer');
    }
}
