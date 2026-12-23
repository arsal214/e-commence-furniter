<?php

namespace Tests\Feature;

use App\Models\Seller;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class PayoutScheduleTest extends TestCase
{
    use RefreshDatabase;

    public function test_payout_date_follows_the_chosen_schedule(): void
    {
        $released = Carbon::parse('2026-12-28 15:00'); // delivered Fri Dec 25, held 3 days
        foreach (['daily' => '2026-12-29', 'weekly' => '2027-01-04', 'monthly' => '2027-01-01'] as $schedule => $date) {
            $this->assertSame("$date 06:00", (new Seller(['payout_schedule' => $schedule]))->payoutDate($released)->format('Y-m-d H:i'), $schedule);
        }
    }

    public function test_a_seller_can_change_the_schedule_and_sees_held_money(): void
    {
        $seller = Seller::create(['user_id' => User::factory()->create()->id, 'store_name' => 'S', 'slug' => 's', 'owner_name' => 'O', 'onboarding_step' => 'done', 'status' => 'approved']);
        $this->actingAs($seller->user)->post(route('seller.payouts.schedule'), ['payout_schedule' => 'weekly'])->assertSessionHas('status');
        $this->assertSame('weekly', $seller->fresh()->payout_schedule);
        $this->post(route('seller.payouts.schedule'), ['payout_schedule' => 'hourly'])->assertSessionHasErrors('payout_schedule');
        $this->get(route('seller.payouts'))->assertOk()->assertSee('On hold');
    }
}
