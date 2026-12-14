<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Dispute;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductQuestion;
use App\Models\Review;
use App\Models\Seller;
use App\Models\SellerFeedback;
use App\Models\Shipment;
use App\Models\User;
use App\Services\CartService;
use App\Services\LowStockAlerts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PhaseOneTest extends TestCase
{
    use RefreshDatabase;

    private Seller $seller;
    private User $buyer;
    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seller = Seller::create(['user_id' => User::factory()->create()->id, 'store_name' => 'Oak', 'slug' => 'oak', 'owner_name' => 'O', 'onboarding_step' => 'done', 'status' => 'approved']);
        $this->buyer = User::factory()->create();
        $cat = Category::create(['name' => 'Tables', 'is_active' => true]);
        $this->product = Product::create(['name' => 'Oak table', 'slug' => 'oak-table', 'category_id' => $cat->id, 'seller_id' => $this->seller->id,
            'price' => 100, 'stock' => 10, 'is_active' => true, 'moderation_status' => 'approved']);
    }

    private function order(string $shipStatus): array
    {
        $order = Order::create(['user_id' => $this->buyer->id, 'name' => 'B', 'email' => $this->buyer->email, 'phone' => '1', 'city' => 'x', 'address' => 'a', 'payment_method' => 'stripe',
            'payment_status' => 'paid', 'subtotal' => 100, 'shipping_cost' => 0, 'total' => 100, 'status' => 'processing', 'shipping' => 'free', 'tracking_number' => 'FRN-' . strtoupper(uniqid())]);
        $order->items()->create(['product_id' => $this->product->id, 'seller_id' => $this->seller->id, 'name' => 'Oak table', 'price' => 100, 'qty' => 1, 'total' => 100]);
        $s = Shipment::create(['order_id' => $order->id, 'seller_id' => $this->seller->id, 'status' => $shipStatus, 'gross' => 100, 'fee' => 5, 'net' => 95]);

        return [$order, $s];
    }

    public function test_question_is_answered_publicly(): void
    {
        $this->actingAs($this->buyer)->post(route('questions.store', 'oak-table'), ['question' => 'Is it solid oak?'])->assertSessionHasNoErrors();
        $q = ProductQuestion::sole();
        $this->actingAs($this->buyer)->get(route('product-details', 'oak-table'))->assertSee('waiting for the seller');

        $this->actingAs($this->seller->user)->get(route('seller.questions'))->assertSee('Is it solid oak?');
        $this->actingAs($this->seller->user)->post(route('seller.questions.answer', $q), ['answer' => 'Yes, solid white oak.']);
        $this->get(route('product-details', 'oak-table'))->assertSee('Yes, solid white oak.');

        // Another seller cannot answer it.
        $other = Seller::create(['user_id' => User::factory()->create()->id, 'store_name' => 'X', 'slug' => 'x', 'owner_name' => 'X', 'onboarding_step' => 'done', 'status' => 'approved']);
        $this->actingAs($other->user)->post(route('seller.questions.answer', $q), ['answer' => 'No'])->assertNotFound();
    }

    public function test_volume_pricing_counts_the_whole_product(): void
    {
        $this->product->update(['volume_tiers' => [['qty' => 2, 'percent' => 5], ['qty' => 4, 'percent' => 10]]]);
        $cart = app(CartService::class);
        $cart->add($this->product, 1);
        $this->assertSame(100.0, (float) collect($cart->items())->first()['price']);
        $cart->add($this->product, 3);
        $this->assertSame(90.0, (float) collect($cart->items())->first()['price']);
        $this->assertSame(360.0, $cart->total());
    }

    public function test_review_photos_and_one_helpful_vote_each(): void
    {
        Storage::fake('public');
        $this->actingAs($this->buyer)->post(route('product.review.store', 'oak-table'), ['rating' => 5, 'comment' => 'Great',
            'photos' => [UploadedFile::fake()->image('a.jpg', 800, 600)]])->assertSessionHasNoErrors();
        $review = Review::sole();
        $this->assertCount(1, $review->photos);

        $voter = User::factory()->create();
        $this->actingAs($voter)->post(route('reviews.helpful', $review));
        $this->actingAs($voter)->post(route('reviews.helpful', $review));
        $this->actingAs($this->buyer)->post(route('reviews.helpful', $review))->assertForbidden(); // not your own
        $this->assertSame(1, $review->fresh()->helpful_count);
        $this->get(route('product-details', 'oak-table'))->assertSee('1 person found this helpful')->assertSee(Storage::url($review->photos[0]));
    }

    public function test_cancel_request_blocks_shipping_until_answered(): void
    {
        [$order, $s] = $this->order('pending');
        $this->actingAs($this->buyer)->get('/my-account/orders')->assertSee('Cancel order');
        $this->actingAs($this->buyer)->post(route('account.cancel'), ['order' => $order->tracking_number, 'seller' => $this->seller->uuid]);
        $this->assertSame(1, Dispute::where('reason', 'cancel_request')->count());
        $this->actingAs($this->buyer)->get('/my-account/orders')->assertSee('Cancellation requested');

        $this->actingAs($this->seller->user)->post(route('seller.orders.ship', $s), ['carrier' => 'USPS', 'tracking' => '940010000000'])
            ->assertSessionHas('error');
        $this->assertSame('pending', $s->fresh()->status);
    }

    public function test_buyer_rates_a_delivered_order_and_store_shows_it(): void
    {
        [$order] = $this->order('delivered');
        $this->actingAs($this->buyer)->post(route('feedback.store'), ['order' => $order->tracking_number, 'seller' => $this->seller->uuid, 'rating' => 5]);
        $this->actingAs($this->buyer)->post(route('feedback.store'), ['order' => $order->tracking_number, 'seller' => $this->seller->uuid, 'rating' => 4]); // ignored: a rating is final
        $this->assertSame(5, (int) SellerFeedback::sole()->rating);
        $this->assertSame(['count' => 1, 'positive' => 100, 'avg' => 5.0], $this->seller->feedbackScore());

        // Not delivered yet: no rating.
        [$pending] = $this->order('pending');
        $this->actingAs($this->buyer)->post(route('feedback.store'), ['order' => $pending->tracking_number, 'seller' => $this->seller->uuid, 'rating' => 1])->assertNotFound();
    }

    public function test_recently_viewed_and_buy_again(): void
    {
        $other = $this->product->replicate(['uuid'])->fill(['name' => 'Pine chair', 'slug' => 'pine-chair']);
        $other->save();
        $this->get(route('product-details', 'pine-chair'));
        $this->get(route('product-details', 'oak-table'))->assertSee('Recently viewed')->assertSee('Pine chair');

        $this->order('delivered');
        $this->actingAs($this->buyer)->get('/my-account/orders')->assertSee('Buy it again');
    }

    public function test_sell_similar_and_low_stock_alert(): void
    {
        $this->actingAs($this->seller->user)->get(route('seller.products.create', ['from' => $this->product->id]))->assertOk()->assertSee('Oak table (copy)');

        Mail::fake();
        $this->product->update(['stock' => 2]);
        $this->assertSame(1, app(LowStockAlerts::class)->run());
        $this->assertSame(0, app(LowStockAlerts::class)->run()); // once a day
        $this->actingAs($this->seller->user)->get(route('seller.products.index', ['status' => 'low']))->assertSee('Oak table');
    }

    public function test_receipt_packing_slip_order_search_and_tracking_link(): void
    {
        [$order, $s] = $this->order('pending');
        [$other] = $this->order('pending');
        $order->update(['is_gift' => true, 'gift_message' => 'Happy birthday']);

        // Buyer: printable receipt for their own order only.
        $this->actingAs($this->buyer)->get(route('account.receipt', $order->tracking_number))->assertOk()->assertSee('Receipt')->assertSee('Oak table')->assertSee('$100.00');
        $this->actingAs(User::factory()->create())->get(route('account.receipt', $order->tracking_number))->assertNotFound();

        // Seller: packing slip; a gift order leaves prices off but keeps the message.
        $seller = $this->seller->user;
        $this->actingAs($seller)->get(route('seller.orders.packing-slip', $s))->assertOk()->assertSee('Packing slip')->assertSee('Happy birthday')->assertDontSee('$100.00');

        // Orders: search by order number, CSV of the same tab.
        $this->actingAs($seller)->get(route('seller.orders', ['q' => $order->tracking_number]))->assertOk()
            ->assertSee($order->tracking_number)->assertDontSee($other->tracking_number)->assertSee('1 order match');
        $csv = $this->actingAs($seller)->get(route('seller.orders.export', ['tab' => 'pending']))->assertOk()->streamedContent();
        $this->assertStringContainsString($order->tracking_number, $csv);
        $this->assertStringContainsString('1 × Oak table', $csv);

        // Shipped with a known carrier: the buyer gets a link to its tracking page.
        $s->update(['status' => 'shipped', 'carrier' => 'UPS', 'tracking_number' => '1Z 999']);
        $this->assertSame('https://www.ups.com/track?tracknum=1Z999', $s->fresh()->trackingUrl());
        $this->actingAs($this->buyer)->get('/my-account/orders')->assertOk()->assertSee('Track package', false);
    }
}
