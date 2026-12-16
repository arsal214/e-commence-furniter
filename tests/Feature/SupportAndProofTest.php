<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\DeliveryProof;
use App\Models\Order;
use App\Models\Seller;
use App\Models\Shipment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SupportAndProofTest extends TestCase
{
    use RefreshDatabase;

    private function seller(string $slug): Seller
    {
        return Seller::create(['user_id' => User::factory()->create(['role' => 'seller'])->id, 'store_name' => $slug, 'slug' => $slug, 'owner_name' => 'O', 'onboarding_step' => 'done', 'status' => 'approved']);
    }

    public function test_buyer_and_staff_chat_without_breaking_store_messages(): void
    {
        Mail::fake();
        $buyer = User::factory()->create();
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($buyer)->post('/support', ['body' => 'Where is my sofa?'])->assertRedirect(route('support'));
        $this->actingAs($admin)->get('/admin/messages')->assertOk()->assertSee('Where is my sofa?');
        $this->actingAs($admin)->post('/admin/messages/' . $buyer->id, ['body' => 'On its way'])->assertRedirect();
        $this->actingAs($buyer)->get('/support')->assertOk()->assertSee('On its way');
        $this->actingAs($buyer)->get('/my-account/messages')->assertOk();
        $this->actingAs($buyer)->post('/my-account/messages/' . Conversation::first()->id, ['body' => 'x'])->assertNotFound();
        $this->actingAs($buyer)->get('/admin/messages')->assertRedirect();
    }

    public function test_admin_sees_every_part_of_a_store_and_can_edit_it(): void
    {
        $seller = $this->seller('oak');
        $admin = User::factory()->create(['role' => 'admin']);
        $order = Order::create(['name' => 'B', 'email' => 'b@example.com', 'phone' => '1', 'city' => 'Austin', 'address' => '12 Elm Road', 'payment_method' => 'stripe',
            'payment_status' => 'paid', 'subtotal' => 100, 'shipping_cost' => 0, 'total' => 100, 'status' => 'processing', 'shipping' => 'free', 'tracking_number' => 'FRN-2']);
        Shipment::create(['order_id' => $order->id, 'seller_id' => $seller->id, 'status' => 'pending', 'gross' => 100, 'fee' => 5, 'net' => 95]);
        \App\Models\Dispute::create(['order_id' => $order->id, 'seller_id' => $seller->id, 'email' => $order->email, 'reason' => 'damaged', 'details' => 'Broken', 'amount' => 100, 'status' => 'open']);

        foreach (['stats', 'products', 'orders', 'payouts', 'disputes', 'manage', 'info'] as $tab) {
            $r = $this->actingAs($admin)->get("/admin/sellers/{$seller->id}?tab={$tab}");
            $this->assertSame(200, $r->status(), $tab);
        }
        $this->actingAs($admin)->get("/admin/sellers/{$seller->id}?tab=orders")->assertSee('12 Elm Road');
        $this->actingAs($admin)->get('/admin/disputes')->assertSee('12 Elm Road');
        $this->actingAs($admin)->put("/admin/sellers/{$seller->id}", ['store_name' => 'Oak & Co', 'handling_days' => array_key_first(\App\Http\Controllers\Seller\SettingsController::HANDLING),
            'return_window_days' => \App\Http\Controllers\Seller\SettingsController::RETURN_WINDOWS[0]])->assertSessionHasNoErrors();
        $this->assertSame('Oak & Co', $seller->fresh()->store_name);
        $this->actingAs($seller->user)->put("/admin/sellers/{$seller->id}", [])->assertStatus(302);
    }

    public function test_admin_can_read_a_buyer_seller_chat_from_messages_and_disputes(): void
    {
        Mail::fake();
        $seller = $this->seller('oak');
        $buyer = User::factory()->create();
        $chat = Conversation::create(['buyer_id' => $buyer->id, 'seller_id' => $seller->id, 'last_message_at' => now()]);
        $chat->messages()->create(['from' => 'buyer', 'body' => 'Is the oak solid?']);
        $order = Order::create(['user_id' => $buyer->id, 'name' => 'B', 'email' => $buyer->email, 'phone' => '1', 'city' => 'x', 'address' => 'a', 'payment_method' => 'stripe',
            'payment_status' => 'paid', 'subtotal' => 100, 'shipping_cost' => 0, 'total' => 100, 'status' => 'processing', 'shipping' => 'free', 'tracking_number' => 'FRN-3']);
        \App\Models\Dispute::create(['order_id' => $order->id, 'seller_id' => $seller->id, 'email' => $order->email, 'reason' => 'damaged', 'details' => 'Broken', 'amount' => 100, 'status' => 'open']);
        $admin = User::factory()->create(['role' => 'admin']);
        $url = route('admin.messages', ['u' => $buyer->id, 'c' => $chat->id]);

        $this->actingAs($admin)->get("/admin/messages?u={$buyer->id}")->assertOk()->assertSee(route('admin.sellers.show', $seller->id))->assertSee($url);
        $this->actingAs($admin)->get($url)->assertOk()->assertSee('Is the oak solid?')->assertSee('Read only');
        $this->assertNull($chat->messages()->first()->read_at);
        $this->actingAs($admin)->get('/admin/messages?u=' . User::factory()->create()->id . "&c={$chat->id}")->assertNotFound();
        $this->actingAs($admin)->get('/admin/disputes')->assertOk()->assertSee(route('admin.sellers.show', $seller->id))->assertSee($url);
    }

    public function test_claim_photos_and_seller_proof(): void
    {
        Mail::fake();
        Storage::fake(DeliveryProof::DISK);
        $seller = $this->seller('oak');
        $buyer = User::factory()->create();
        $order = Order::create(['user_id' => $buyer->id, 'name' => 'B', 'email' => $buyer->email, 'phone' => '1', 'city' => 'x', 'address' => 'a', 'payment_method' => 'stripe',
            'payment_status' => 'paid', 'subtotal' => 100, 'shipping_cost' => 0, 'total' => 100, 'status' => 'processing', 'shipping' => 'free', 'tracking_number' => 'FRN-1']);
        $order->items()->create(['seller_id' => $seller->id, 'name' => 'Table', 'price' => 100, 'qty' => 1, 'total' => 100, 'shipping' => 0]);
        $ship = Shipment::create(['order_id' => $order->id, 'seller_id' => $seller->id, 'status' => 'shipped', 'gross' => 100, 'fee' => 5, 'net' => 95]);

        $this->actingAs($buyer)->get('/my-account/orders')->assertOk()->assertSee('track-order?tracking=FRN-1', false);
        $this->actingAs($buyer)->post('/my-account/refunds', ['order' => 'FRN-1', 'seller' => $seller->uuid, 'reason' => 'damaged', 'details' => 'The leg is broken in two.',
            'photos' => [UploadedFile::fake()->image('leg.jpg')]])->assertRedirect('/my-account/returns');
        $this->actingAs($seller->user)->post("/seller/orders/{$ship->id}/proofs", ['photos' => [UploadedFile::fake()->image('door.jpg')]])->assertSessionHasNoErrors();

        $this->assertSame(2, DeliveryProof::where('seller_id', $seller->id)->count());
        $proof = DeliveryProof::first();
        $this->actingAs($seller->user)->get('/seller/orders?tab=shipped')->assertOk()->assertSee('Buyer photo');
        $this->actingAs($seller->user)->get("/seller/orders/{$ship->id}/proofs/{$proof->id}")->assertOk();
        $this->actingAs($this->seller('pine')->user)->get("/seller/orders/{$ship->id}/proofs/{$proof->id}")->assertNotFound();
        $this->actingAs(User::factory()->create(['role' => 'admin']))->get('/admin/disputes')->assertOk()->assertSee('Seller delivery proof');
    }
}
