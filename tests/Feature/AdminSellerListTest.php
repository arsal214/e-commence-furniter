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
        $this->assertSame([], AdminViews::sellers(Request::create('/admin/sellers'))['appRows']);
    }

    public function test_stripe_codes_are_readable(): void
    {
        $this->assertSame(
            ['Overdue: Stripe has paused this account until these are sent', 'Home address', 'Social Security number (SSN)', 'Extra question from Stripe: other form'],
            \App\Services\SellerVerification::readable('requirements.past_due. individual.address.city, individual.address.state, individual.id_number, interv_1Ab.other_form'),
        );
        $this->assertSame([], \App\Services\SellerVerification::readable(null));
    }
}
