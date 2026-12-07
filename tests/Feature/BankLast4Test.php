<?php

namespace Tests\Feature;

use App\Models\Seller;
use App\Models\User;
use App\Services\SellerBilling;
use App\Support\SellerViews;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Stripe\StripeClient;
use Tests\TestCase;

class BankLast4Test extends TestCase
{
    use RefreshDatabase;

    public function test_payouts_show_the_bank_digits_not_the_stripe_account_id(): void
    {
        $seller = Seller::create(['user_id' => User::factory()->create()->id, 'owner_name' => 'Sam', 'store_name' => 'Oak', 'stripe_account_id' => 'acct_1ZZZZ']);
        $accounts = new class
        {
            public function retrieve(): object
            {
                return (object) ['external_accounts' => (object) ['data' => [(object) ['last4' => '1111', 'default_for_currency' => false], (object) ['last4' => '6789', 'default_for_currency' => true]]]];
            }
        };
        $this->app->instance(SellerBilling::class, new class($accounts) extends SellerBilling
        {
            public function __construct(private object $accounts) {}

            protected function stripe(): StripeClient
            {
                return new class($this->accounts) extends StripeClient
                {
                    public function __construct(public object $fakeAccounts) {}

                    public function __get($name)
                    {
                        return $this->fakeAccounts;
                    }
                };
            }
        });

        $line = SellerViews::payouts($seller->fresh())['bankLine'];
        $this->assertStringContainsString('Account ••6789', $line);
        $this->assertStringNotContainsString('ZZZZ', $line);
    }
}
