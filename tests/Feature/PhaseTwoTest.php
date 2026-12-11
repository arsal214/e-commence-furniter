<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Offer;
use App\Models\Order;
use App\Models\Product;
use App\Models\SavedSearch;
use App\Models\Seller;
use App\Models\Shipment;
use App\Models\User;
use App\Models\Wishlist;
use App\Services\ShopperAlerts;
use App\Services\StripeTransfers;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PhaseTwoTest extends TestCase
{
    use RefreshDatabase;

    private Seller $seller;
    private User $buyer;
    private Category $cat;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seller = Seller::create(['user_id' => User::factory()->create()->id, 'store_name' => 'Oak', 'slug' => 'oak', 'owner_name' => 'O', 'onboarding_step' => 'done', 'status' => 'approved']);
        $this->buyer = User::factory()->create();
        $this->cat = Category::create(['name' => 'Tables', 'is_active' => true, 'specifics' => ['Material']]);
    }

    private function product(string $name, array $extra = []): Product
    {
        return Product::create($extra + ['name' => $name, 'slug' => \Illuminate\Support\Str::slug($name), 'category_id' => $this->cat->id, 'seller_id' => $this->seller->id,
            'price' => 100, 'stock' => 5, 'is_active' => true, 'moderation_status' => 'approved', 'condition' => 'new']);
    }

    public function test_condition_offer_and_item_specific_filters(): void
    {
        $this->product('Oak table', ['specifications' => [['label' => 'Material', 'value' => 'Oak']], 'accepts_offers' => true]);
        $this->product('Pine table', ['specifications' => [['label' => 'Material', 'value' => 'Pine']], 'condition' => 'used']);

        $this->get('/category/tables?spec[Material]=Oak')->assertSee('Oak table')->assertDontSee('Pine table')->assertSee('Pine (1)');
        $this->get('/category/tables?condition[]=used')->assertSee('Pine table')->assertDontSee('Oak table');
        $this->get('/shop?offers=1')->assertSee('Oak table')->assertDontSee('Pine table');
    }

    public function test_address_state_list_is_searchable(): void
    {
        $page = $this->actingAs(\App\Models\User::factory()->create())->get('/my-account/wallet')->assertOk()->getContent();
        $this->assertStringContainsString('name="state" required data-searchable', $page);
        $this->assertStringContainsString('js/pg-forms.js', $page);
    }

    public function test_lists_scroll_instead_of_paging(): void
    {
        foreach (range(1, 30) as $i) {
            $this->product("Table {$i}");
        }
        $first = $this->get('/category/tables')->assertOk()->assertDontSee('30 results')->assertDontSee('Page 1 of 2');
        $this->assertStringContainsString('rel="next" data-more', $first->getContent());
        $this->assertStringContainsString('data-grid', $first->getContent());
        $this->assertStringNotContainsString('data-more', $this->get('/category/tables?page=2')->assertOk()->getContent()); // last page: nothing more to load
    }

    public function test_saved_search_emails_only_new_matches(): void
    {
        Mail::fake();
        $this->product('Oak table');
        $this->actingAs($this->buyer)->post(route('saved-searches.store'), ['url' => url('/search?q=table&evil=1')])->assertSessionHas('success');
        $search = SavedSearch::sole();
        $this->assertSame(['q' => 'table'], $search->params);
        $this->assertSame(0, app(ShopperAlerts::class)->savedSearches()); // nothing new yet

        $this->product('Walnut table');
        $this->assertSame(1, app(ShopperAlerts::class)->savedSearches());
        $this->assertSame(0, app(ShopperAlerts::class)->savedSearches());
        $this->actingAs($this->buyer)->get('/my-account/searches')->assertSee('table');

        // A page that is not a listing cannot be saved.
        $this->actingAs($this->buyer)->post(route('saved-searches.store'), ['url' => url('/my-account')])->assertStatus(422);
    }

    public function test_wishlist_price_drop_and_restock_told_once(): void
    {
        Mail::fake();
        $p = $this->product('Oak table', ['stock' => 0]);
        Wishlist::create(['user_id' => $this->buyer->id, 'product_id' => $p->id]);
        $this->assertSame(0, app(ShopperAlerts::class)->watchlist());

        $p->update(['sale_price' => 80, 'stock' => 3]);
        $this->assertSame(1, app(ShopperAlerts::class)->watchlist());
        $this->assertSame(0, app(ShopperAlerts::class)->watchlist());
    }

    public function test_store_sections_and_scheduled_listing(): void
    {
        $section = $this->seller->sections()->create(['name' => 'Dining']);
        $this->product('Oak table', ['store_section_id' => $section->id]);
        $this->product('Pine stool');
        $this->product('Future lamp', ['starts_at' => now()->addDay()]);

        $this->get($this->seller->url() . '?section=' . $section->id)->assertSee('Oak table')->assertDontSee('Pine stool');
        $this->get($this->seller->url())->assertSee('Pine stool')->assertDontSee('Future lamp');
        $this->actingAs($this->seller->user)->get(route('seller.products.index', ['status' => 'scheduled']))->assertSee('Future lamp');
        $this->actingAs($this->seller->user)->get(route('seller.storefront'))->assertOk()->assertSee('Dining');
        $this->actingAs($this->seller->user)->get(route('seller.products.create'))->assertOk()->assertSee('Store section');
    }

    public function test_offer_to_watchers_once_a_week(): void
    {
        Mail::fake();
        $p = $this->product('Oak table');
        Wishlist::create(['user_id' => $this->buyer->id, 'product_id' => $p->id]);

        $this->actingAs($this->seller->user)->post(route('seller.products.watcher-offer', $p), ['percent' => 20])->assertSessionHas('status');
        $offer = Offer::sole();
        $this->assertSame([80.0, 'accepted', true], [$offer->agreedPrice(), $offer->state(), $offer->from_seller]);
        $this->actingAs($this->buyer)->get(route('product-details', 'oak-table'))->assertSee('The seller sent you an offer');

        $this->actingAs($this->seller->user)->post(route('seller.products.watcher-offer', $p), ['percent' => 30])->assertSessionHas('error');
    }

    public function test_bulk_edit(): void
    {
        $a = $this->product('Oak table', ['sale_price' => 95]);
        $b = $this->product('Pine table');
        $this->actingAs($this->seller->user)->post(route('seller.products.bulk'), ['ids' => [$a->id, $b->id], 'action' => 'price_pct', 'value' => -10]);
        $this->assertSame(['90.00', null, '90.00'], [$a->fresh()->price, $a->fresh()->sale_price, $b->fresh()->price]); // sale above new price dropped

        $this->actingAs($this->seller->user)->post(route('seller.products.bulk'), ['ids' => [$a->id], 'action' => 'stock_set', 'value' => 12]);
        $this->actingAs($this->seller->user)->post(route('seller.products.bulk'), ['ids' => [$b->id], 'action' => 'end']);
        $this->assertSame([12, false], [$a->fresh()->stock, $b->fresh()->is_active]);

        // Another seller's ids are ignored.
        $other = Seller::create(['user_id' => User::factory()->create()->id, 'store_name' => 'X', 'slug' => 'x', 'owner_name' => 'X', 'onboarding_step' => 'done', 'status' => 'approved']);
        $this->actingAs($other->user)->post(route('seller.products.bulk'), ['ids' => [$a->id], 'action' => 'end']);
        $this->assertTrue($a->fresh()->is_active);
    }

    public function test_partial_then_full_refund_never_exceeds_the_total(): void
    {
        Mail::fake();
        $refunds = [];
        $this->mock(StripeTransfers::class, function ($m) use (&$refunds) {
            $m->shouldReceive('refund')->andReturnUsing(function ($o, $amount) use (&$refunds) {
                $refunds[] = $amount;

                return 're_' . count($refunds);
            });
        });
        $order = Order::create(['user_id' => $this->buyer->id, 'name' => 'B', 'email' => $this->buyer->email, 'phone' => '1', 'city' => 'x', 'address' => 'a', 'payment_method' => 'stripe',
            'stripe_payment_intent' => 'pi_1', 'payment_status' => 'paid', 'subtotal' => 100, 'shipping_cost' => 0, 'total' => 100, 'status' => 'processing', 'shipping' => 'free', 'tracking_number' => 'FRN-77']);
        $s = Shipment::create(['order_id' => $order->id, 'seller_id' => $this->seller->id, 'status' => 'shipped', 'gross' => 100, 'fee' => 5, 'net' => 95]);

        $this->actingAs($this->seller->user)->post(route('seller.orders.refund.partial', $s), ['amount' => 30, 'reason' => 'Small scratch'])->assertSessionHas('status');
        $s->refresh();
        $this->assertSame(['30.00', '66.50', 'shipped'], [$s->refunded_amount, $s->net, $s->status]);

        $this->actingAs($this->seller->user)->post(route('seller.orders.refund.partial', $s), ['amount' => 80, 'reason' => 'Too much'])->assertSessionHas('error');
        $this->actingAs($this->seller->user)->post(route('seller.orders.refund', $s));
        $this->assertSame([30.0, 70.0], $refunds);
        $this->assertSame(['refunded', '0.00'], [$s->fresh()->status, $s->fresh()->net]);
    }
}
