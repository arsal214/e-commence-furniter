<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Seller;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ListingRequirementsTest extends TestCase
{
    use RefreshDatabase;

    public function test_clothing_cannot_be_published_without_sizes_and_details(): void
    {
        Storage::fake('public');
        $top = Category::create(['name' => 'Fashion', 'is_active' => true]);
        $leaf = Category::create(['name' => "Men's Clothing", 'parent_id' => $top->id, 'is_active' => true]);
        $seller = Seller::create(['user_id' => User::factory()->create()->id, 'store_name' => 'S', 'slug' => 's', 'owner_name' => 'O', 'onboarding_step' => 'done', 'status' => 'approved']);
        $this->actingAs($seller->user);
        $form = ['name' => 'Cotton shirt', 'category_id' => $leaf->id, 'price' => 20, 'stock' => 5, 'condition' => 'new', 'is_active' => 1,
            'image' => UploadedFile::fake()->image('a.jpg', 800, 800)];

        $this->get(route('seller.products.create'))->assertOk();
        $this->post(route('seller.products.store'), $form)->assertSessionHasErrors(['description', 'sizes', 'specifics.Brand', 'specifics.Color', 'specifics.Material', 'specifics.Department']);
        $this->assertSame(0, $seller->products()->count());

        $this->post(route('seller.products.store'), $form + ['description' => 'Soft cotton shirt with a button collar.', 'brand' => 'Acme',
            'specifics' => ['Color' => 'Blue', 'Material' => 'Cotton', 'Department' => 'Men'], 'sizes' => [['value' => 'M', 'stock' => 5]]])->assertSessionHasNoErrors();
        $this->assertSame('approved', $seller->products()->sole()->moderation_status);
    }

    public function test_a_title_in_the_wrong_department_waits_for_the_team(): void
    {
        $leaf = fn (string $top, string $sub) => Category::create(['name' => $sub, 'is_active' => true,
            'parent_id' => Category::firstOrCreate(['name' => $top], ['is_active' => true])->id]);
        $screen = app(\App\Services\ListingScreen::class);
        $furniture = $leaf('Furniture', 'Living Room');
        $fashion = $leaf('Fashion', 'Tops');

        $this->assertSame('Fashion', $screen->betterCategory("Blue cotton shirt - size M", $furniture));
        $this->assertNull($screen->betterCategory('Blue cotton shirt', $fashion));
        foreach (['Shirt rack', 'Sofa cover', 'Cushion for sofa', 'Laptop bag'] as $title) {
            $this->assertNull($screen->betterCategory($title, $furniture), $title);
        }

        $state = app(\App\Http\Controllers\Seller\ProductController::class)->reviewState(['name' => 'Linen shirt', 'category_id' => $furniture->id]);
        $this->assertSame('flagged', $state['moderation_status']);
    }
}
