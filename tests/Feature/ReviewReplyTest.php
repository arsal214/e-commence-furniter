<?php

namespace Tests\Feature;

use App\Models\{Category, Product, Review, Seller, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReviewReplyTest extends TestCase
{
    use RefreshDatabase;

    public function test_seller_reply_shows_on_product_page_and_to_the_buyer(): void
    {
        $su = User::factory()->create(['role' => 'seller']);
        $seller = Seller::create(['user_id' => $su->id, 'store_name' => 'Oak Co', 'slug' => 'oak', 'owner_name' => 'O', 'onboarding_step' => 'done', 'status' => 'approved']);
        $cat = Category::forceCreate(['name' => 'Tables', 'slug' => 'tables', 'is_active' => true]);
        $p = Product::forceCreate(['name' => 'Oak table', 'slug' => 'oak-table', 'price' => 50, 'stock' => 3, 'category_id' => $cat->id, 'is_active' => true, 'seller_id' => $seller->id, 'moderation_status' => 'approved']);
        $buyer = User::factory()->create();
        $r = Review::forceCreate(['product_id' => $p->id, 'user_id' => $buyer->id, 'reviewer_name' => 'Ann', 'rating' => 4, 'comment' => 'Nice table']);

        $this->actingAs($su)->post(route('seller.reviews.reply', $r->id), ['reply' => 'Thanks so much Ann'])->assertSessionHasNoErrors();
        $this->assertSame('Thanks so much Ann', $r->fresh()->seller_reply);

        $this->get('/product-details/oak-table')->assertOk()->assertSee('Thanks so much Ann');
        $this->actingAs($buyer)->get('/my-account/reviews')->assertOk()->assertSee('Thanks so much Ann');
    }

    public function test_seller_replies_once_to_an_order_rating_and_the_buyer_sees_it(): void
    {
        $su = User::factory()->create(['role' => 'seller']);
        $seller = Seller::create(['user_id' => $su->id, 'store_name' => 'Oak Co', 'slug' => 'oak', 'owner_name' => 'O', 'onboarding_step' => 'done', 'status' => 'approved']);
        $buyer = User::factory()->create();
        $order = \App\Models\Order::create(['user_id' => $buyer->id, 'name' => 'B', 'email' => $buyer->email, 'phone' => '1', 'city' => 'x', 'address' => 'a', 'payment_method' => 'stripe',
            'payment_status' => 'paid', 'subtotal' => 10, 'shipping_cost' => 0, 'total' => 10, 'status' => 'delivered', 'shipping' => 'free', 'tracking_number' => 'FRN-9']);
        $order->items()->create(['seller_id' => $seller->id, 'name' => 'Table', 'price' => 10, 'qty' => 1, 'total' => 10, 'shipping' => 0]);
        \App\Models\Shipment::create(['order_id' => $order->id, 'seller_id' => $seller->id, 'status' => 'delivered', 'gross' => 10, 'fee' => 1, 'net' => 9]);
        $f = \App\Models\SellerFeedback::create(['seller_id' => $seller->id, 'user_id' => $buyer->id, 'order_id' => $order->id, 'rating' => 5, 'comment' => 'Fast shipping']);

        $this->actingAs($su)->get('/seller/performance')->assertOk()->assertSee('Fast shipping');
        $this->actingAs($su)->post(route('seller.ratings.reply', $f->id), ['reply' => 'Glad it arrived'])->assertSessionHasNoErrors();
        $this->actingAs($su)->post(route('seller.ratings.reply', $f->id), ['reply' => 'Changed my mind'])->assertSessionHas('error');
        $this->assertSame('Glad it arrived', $f->fresh()->seller_reply);
        $this->actingAs($buyer)->get('/my-account/orders')->assertOk()->assertSee('Glad it arrived');

        $other = User::factory()->create(['role' => 'seller']);
        Seller::create(['user_id' => $other->id, 'store_name' => 'Other', 'slug' => 'other', 'owner_name' => 'O', 'onboarding_step' => 'done', 'status' => 'approved']);
        $this->actingAs($other)->post(route('seller.ratings.reply', $f->id), ['reply' => 'Not mine'])->assertNotFound();
    }

    public function test_admin_opening_a_seller_document_is_audited_in_the_database(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $seller = Seller::create(['user_id' => User::factory()->create(['role' => 'seller'])->id, 'store_name' => 'Oak Co', 'slug' => 'oak', 'owner_name' => 'O', 'onboarding_step' => 'done', 'status' => 'approved']);
        \Illuminate\Support\Facades\Storage::disk('local')->put('docs/a.pdf', 'x');
        $seller->documents()->create(['type' => 'address_proof', 'path' => 'docs/a.pdf', 'original_name' => 'a.pdf', 'mime' => 'application/pdf', 'size' => 1]);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get("/admin/sellers/{$seller->id}/documents/address_proof")->assertOk();
        $this->assertDatabaseHas('admin_actions', ['action' => 'seller.document_view', 'subject_id' => $seller->id]);
    }
}
