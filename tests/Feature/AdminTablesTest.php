<?php

namespace Tests\Feature;

use App\Models\{AdminAction, Category, EmailLog, NewsletterSubscriber, Order, Product, Review, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminTablesTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_admin_list_renders_all_rows_for_datatables(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $buyer = User::factory()->create();
        $cat = Category::forceCreate(['name' => 'Tables', 'slug' => 'tables', 'is_active' => true]);
        foreach (range(1, 30) as $n) {
            $p = Product::forceCreate(['name' => "Chair $n", 'slug' => "chair-$n", 'price' => $n, 'stock' => $n, 'category_id' => $cat->id, 'is_active' => true]);
            Order::create(['user_id' => $buyer->id, 'name' => 'B', 'email' => $buyer->email, 'phone' => '1', 'city' => 'x', 'address' => 'a', 'payment_method' => 'stripe',
                'payment_status' => 'paid', 'subtotal' => $n, 'shipping_cost' => 0, 'total' => $n, 'status' => 'processing', 'shipping' => 'free', 'tracking_number' => "T$n"]);
        }
        Review::forceCreate(['product_id' => $p->id, 'reviewer_name' => 'Ann', 'rating' => 4, 'comment' => 'good']);
        EmailLog::forceCreate(['to_email' => 'a@example.com', 'subject' => 'Hi', 'status' => 'sent', 'sent_at' => now()]);
        AdminAction::log('seller.edit', $buyer, 'changed name');
        NewsletterSubscriber::forceCreate(['email' => 's@example.com']);

        foreach (['/admin/orders', '/admin/products', '/admin/customers', '/admin/customers?tab=subscribers', '/admin/reviews', '/admin/categories',
            '/admin/email-logs', '/admin/audit-log', '/admin/email-templates', '/admin/sliders', '/admin/welcome-offer'] as $url) {
            $r = $this->actingAs($admin)->get($url);
            $this->assertSame(200, $r->status(), $url);
            $this->assertStringContainsString('dataTables.min.js', $r->getContent(), $url);
        }
        // Past the old page size: the last row is on the same page now.
        $this->actingAs($admin)->get('/admin/orders')->assertSee('#' . Order::min('id'));
        $this->actingAs($admin)->get('/admin/products')->assertSee('Chair 1<', false);
    }

    public function test_html_descriptions_show_as_text_and_performance_page_loads(): void
    {
        $this->assertSame("Solid oak\n• Seats 6\n• Free setup <b>x</b>", \App\Support\PageViews::plainText('<p>Solid <strong>oak</strong></p><ul><li>Seats 6</li><li>Free setup &lt;b&gt;x&lt;/b&gt;</li></ul><script>alert(1)</script>'));

        $user = User::factory()->create(['role' => 'seller']);
        \App\Models\Seller::create(['user_id' => $user->id, 'store_name' => 'oak', 'slug' => 'oak', 'owner_name' => 'O', 'onboarding_step' => 'done', 'status' => 'approved']);
        $this->actingAs($user)->get('/seller/performance')->assertOk();
    }
}
