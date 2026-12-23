<?php

return [
    // The only thing a seller pays: a share of each sale, plus an extra share while promoted listings are on.
    // Card processing comes out of the platform's commission.
    'commission_percent' => 10,
    // Turn on once Klarna / Afterpay are enabled in the Stripe dashboard; the product page then advertises paying in 4.
    'pay_later' => env('PAY_LATER_ENABLED', false),
    'promoted_percent' => 1,
    // Admin > Store Settings > Mobile app: show "Open seller sign-up" on the app's Sell tab.
    'mobile_seller_signup' => true,
    // Both switches are set from Admin > Finance.
    'payouts_auto' => true,
    'commission_auto_withdraw' => false,

    // Optional ipapi.co key; the free tier works without one (see App\Services\GeoIp).
    'geo_ip_key' => env('GEO_IP_KEY'),

    // Without carrier tracking feeds, a shipped parcel counts as delivered this many days after it
    // shipped unless the buyer has an open claim. A buyer can also confirm delivery earlier.
    'auto_deliver_days' => (int) env('MARKET_AUTO_DELIVER_DAYS', 7),

    // Claims can be opened this many days after the order.
    'claim_window_days' => 90,

    // Smallest payout worth a bank transfer.
    'min_payout' => 1.00,
];
