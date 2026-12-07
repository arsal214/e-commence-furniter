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
        }
        $this->assertSame([], AdminViews::sellers(Request::create('/admin/sellers'))['appRows']);
    }
}
