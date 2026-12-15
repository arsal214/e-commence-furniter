<?php

namespace Tests\Feature;

use App\Models\Seller;
use App\Models\User;
use App\Support\AdminViews;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class AdminSellerListTest extends TestCase
{
    use RefreshDatabase;

    public function test_unfinished_sign_ups_are_listed(): void
    {
        Seller::create(['user_id' => User::factory()->create()->id, 'owner_name' => 'Half Way']);

        foreach (['draft', 'all'] as $tab) {
            $rows = AdminViews::sellers(Request::create('/admin/sellers', 'GET', ['tab' => $tab]))['appRows'];
            $this->assertSame('Half Way', $rows[0]['name']);
            $this->assertStringNotContainsString('·  ·', $rows[0]['meta']);
            $this->assertStringStartsWith('Stopped at: ', $rows[0]['note']);
        }
        $this->assertCount(1, AdminViews::sellers(Request::create('/admin/sellers'))['appRows']); // no tab = all sellers
    }

    public function test_stripe_codes_are_readable(): void
    {
        $this->assertSame(
            ['Overdue: Stripe has paused this account until these are sent', 'Home address', 'Social Security number (SSN)', 'Extra question from Stripe: other form'],
            \App\Services\SellerVerification::readable('requirements.past_due. individual.address.city, individual.address.state, individual.id_number, interv_1Ab.other_form'),
        );
        $this->assertSame([], \App\Services\SellerVerification::readable(null));
    }

    public function test_admin_suspends_and_reinstates_a_store(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        $admin = User::factory()->create(['role' => 'admin']);
        $seller = Seller::create(['user_id' => User::factory()->create()->id, 'store_name' => 'Shop', 'slug' => 'shop', 'owner_name' => 'O', 'onboarding_step' => 'done', 'status' => 'approved']);
        $url = route('admin.sellers.decide', $seller);

        $this->actingAs($admin)->post($url, ['action' => 'suspend'])->assertSessionHasErrors('note'); // a reason is required
        $this->actingAs($admin)->post($url, ['action' => 'suspend', 'note' => 'Counterfeit items reported'])->assertSessionHasNoErrors();
        $this->assertSame('suspended', $seller->fresh()->status);
        $this->assertFalse($seller->fresh()->isLive());
        $this->actingAs($admin)->post($url, ['action' => 'suspend', 'note' => 'Again please'])->assertSessionHas('error');

        $this->actingAs($admin)->post($url, ['action' => 'reinstate'])->assertSessionHasNoErrors();
        $this->assertSame('approved', $seller->fresh()->status);
    }

    public function test_reports_page_and_csv(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $order = \App\Models\Order::create(['name' => 'B', 'email' => 'b@x.test', 'phone' => '1', 'city' => 'x', 'address' => 'a', 'payment_method' => 'stripe', 'payment_status' => 'paid',
            'subtotal' => 80, 'shipping_cost' => 0, 'total' => 80, 'status' => 'processing', 'shipping' => 'free', 'tracking_number' => 'FRN-REP1']);
        $order->items()->create(['name' => 'Walnut desk', 'price' => 80, 'qty' => 1, 'total' => 80]);

        $this->actingAs($admin)->get(route('admin.reports.index', ['days' => 7]))->assertOk()->assertSee('$80.00')->assertSee('Walnut desk')->assertSee('Last 7 days');
        $csv = $this->actingAs($admin)->get(route('admin.reports.export', ['days' => 7]))->assertOk()->streamedContent();
        $this->assertStringContainsString('FRN-REP1', $csv);
        $this->actingAs(User::factory()->create())->get(route('admin.reports.index'))->assertRedirect(); // not an admin
    }
}
