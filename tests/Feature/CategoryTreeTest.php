<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Seller;
use App\Models\User;
use Database\Seeders\MarketplaceCategorySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CategoryTreeTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_builds_the_tree_and_is_safe_to_rerun(): void
    {
        $this->seed(MarketplaceCategorySeeder::class);
        $count = Category::count();
        $this->seed(MarketplaceCategorySeeder::class);

        $this->assertSame($count, Category::count());
        $this->assertSame(count(MarketplaceCategorySeeder::TREE), Category::whereNull('parent_id')->count());
        $this->assertTrue(Category::where('slug', 'furniture-sofas-couches')->exists());
    }

    public function test_admin_adds_subcategories_with_the_same_name_under_different_parents(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $pets = Category::create(['name' => 'Pets', 'is_active' => true]);
        $kids = Category::create(['name' => 'Kids', 'is_active' => true]);

        foreach ([$pets, $kids] as $parent) {
            $this->actingAs($admin)->post(route('admin.categories.store'), ['name' => 'Toys', 'parent_id' => $parent->id, 'is_active' => 1])
                ->assertSessionHasNoErrors();
        }
        $this->assertEqualsCanonicalizing(['pets-toys', 'kids-toys'], Category::where('name', 'Toys')->pluck('slug')->all());

        // Same name twice under one parent is refused; a subcategory cannot be a parent.
        $this->actingAs($admin)->post(route('admin.categories.store'), ['name' => 'Toys', 'parent_id' => $pets->id])->assertSessionHasErrors('name');
        $sub = Category::where('slug', 'pets-toys')->first();
        $this->actingAs($admin)->post(route('admin.categories.store'), ['name' => 'Balls', 'parent_id' => $sub->id])->assertSessionHasErrors('parent_id');
        $this->actingAs($admin)->delete(route('admin.categories.destroy', $pets))->assertSessionHas('error');
    }

    public function test_seller_form_lists_categories_with_their_subcategories(): void
    {
        $this->seed(MarketplaceCategorySeeder::class);
        $user = User::factory()->create();
        Seller::create(['user_id' => $user->id, 'store_name' => 'S', 'slug' => 's', 'owner_name' => 'O', 'onboarding_step' => 'done', 'status' => 'approved']);

        $this->actingAs($user)->get(route('seller.products.create'))->assertOk()
            ->assertSee('id="cat-main"', false)
            ->assertSee('data-search=', false)->assertSee('Sofas &amp; Couches', false); // the Category list also matches its subcategories' names
    }

    public function test_old_categories_merge_into_the_tree(): void
    {
        $lamps = Category::create(['name' => 'Lamps', 'slug' => 'lamps', 'is_active' => true, 'image' => 'categories/lamps.jpg']);
        $cushions = Category::create(['name' => 'Cushions', 'slug' => 'cushions', 'is_active' => true]);
        $seller = Seller::create(['user_id' => User::factory()->create()->id, 'store_name' => 'S', 'slug' => 's', 'owner_name' => 'O', 'onboarding_step' => 'done', 'status' => 'approved']);
        $p = \App\Models\Product::create(['name' => 'Desk lamp', 'slug' => 'desk-lamp', 'price' => 20, 'stock' => 3, 'category_id' => $lamps->id, 'seller_id' => $seller->id]);

        $this->artisan('categories:merge-legacy')->assertSuccessful();

        $lighting = Category::where('slug', 'home-kitchen-lighting')->first();
        $this->assertSame($lighting->id, $p->fresh()->category_id);
        $this->assertSame('categories/lamps.jpg', $lighting->image); // photo carried over
        $this->assertNull(Category::find($lamps->id));
        $this->assertSame('cushions', $cushions->fresh()->slug); // nested, URL unchanged
        $this->assertSame(Category::where('slug', 'home-kitchen')->value('id'), $cushions->fresh()->parent_id);
        $this->get('/category/lamps?sort=price')->assertRedirect('/category/home-kitchen-lighting?sort=price')->assertStatus(301);
        $this->artisan('categories:merge-legacy')->assertSuccessful(); // re-running is harmless
    }
}
