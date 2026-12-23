<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('stripe:sync-documents', function () {
    $missing = \App\Models\SellerDocument::whereNull('stripe_file_id')->get();
    $done = $missing->filter(fn ($d) => app(\App\Services\SellerDocumentVault::class)->upload($d))->count();
    $this->info("Copied {$done} of {$missing->count()} documents to Stripe.");
})->purpose('Copy seller documents that are not in Stripe yet');

// Needs one server cron line: * * * * * php artisan schedule:run
Schedule::command('stripe:sync-documents')->dailyAt('05:00')->withoutOverlapping();
Schedule::call(fn () => app(\App\Services\ShipmentService::class)->autoDeliverDue())->hourly()->name('shipments-auto-deliver')->withoutOverlapping();
Schedule::call(fn () => app(\App\Services\PayoutService::class)->releaseDue())->dailyAt('06:00')->name('payouts-release')->withoutOverlapping();
Schedule::call(function () {
    \App\Support\StoreSettings::apply();
    if (config('marketplace.commission_auto_withdraw')) {
        app(\App\Services\FinanceService::class)->withdrawCommission();
    }
})->dailyAt('06:30')->name('commission-withdraw')->withoutOverlapping();
Schedule::call(fn () => app(\App\Services\RewardsService::class)->expireInactive())->dailyAt('04:00')->name('rewards-expire')->withoutOverlapping();
Schedule::call(fn () => app(\App\Services\LowStockAlerts::class)->run())->dailyAt('08:00')->name('low-stock-alerts')->withoutOverlapping();
Schedule::call(fn () => app(\App\Services\ShopperAlerts::class)->run())->dailyAt('09:00')->name('shopper-alerts')->withoutOverlapping();
Schedule::call(fn () => app(\App\Services\AuctionService::class)->closeEnded())->everyMinute()->name('auctions-close')->withoutOverlapping();
Schedule::call(fn () => app(\App\Services\DisputeService::class)->autoRefundReturns())->dailyAt('10:00')->name('return-auto-refunds')->withoutOverlapping();
Schedule::call(fn () => app(\App\Services\Channels\ChannelSync::class)->run())->everyTenMinutes()->name('channel-sync')->withoutOverlapping();
