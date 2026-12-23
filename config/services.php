<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    // Store links for the footer app buttons; leave empty until the apps are published.
    'apps' => [
        'ios' => env('APP_STORE_URL'),
        'android' => env('PLAY_STORE_URL'),
    ],

    // Shipping labels for sellers. Without a token the "Buy label" button is hidden.
    'shippo' => [
        'token' => env('SHIPPO_TOKEN'),
    ],

    // Sellers link their eBay / Amazon accounts (Seller Center › Channels). Each stays hidden until its keys are set.
    'apple' => ['client_id' => env('APPLE_CLIENT_ID', 'com.peytonghalib.app')], // the iOS bundle id

    // Google sign-in (OAuth web client). Authorized redirect URI: {APP_URL}/auth/google/callback
    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'mobile_client_ids' => env('GOOGLE_MOBILE_CLIENT_IDS'), // comma list: the app's web client id, used as the ID token audience
    ],

    'ebay' => [
        'client_id' => env('EBAY_CLIENT_ID'),
        'client_secret' => env('EBAY_CLIENT_SECRET'),
        'ru_name' => env('EBAY_RU_NAME'), // the "RuName" whose accept URL is /seller/channels/ebay/callback
        'sandbox' => env('EBAY_SANDBOX', false),
    ],
    'amazon' => [
        'app_id' => env('AMAZON_SP_APP_ID'),
        'client_id' => env('AMAZON_LWA_CLIENT_ID'),
        'client_secret' => env('AMAZON_LWA_CLIENT_SECRET'),
        'redirect_uri' => env('AMAZON_SP_REDIRECT_URI'), // /seller/channels/amazon/callback, as registered on the app
        'endpoint' => env('AMAZON_SP_ENDPOINT', 'https://sellingpartnerapi-na.amazon.com'),
        'marketplace_id' => env('AMAZON_MARKETPLACE_ID', 'ATVPDKIKX0DER'), // amazon.com
        'beta' => env('AMAZON_SP_BETA', true), // true while the app is a draft
    ],

    'stripe' => [
        'key'    => env('STRIPE_KEY'),
        'secret' => env('STRIPE_SECRET'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
        'connect_webhook_secret' => env('STRIPE_CONNECT_WEBHOOK_SECRET'),
    ],

    'paypal' => [
        'client_id' => env('PAYPAL_CLIENT_ID'),
        'secret'    => env('PAYPAL_SECRET'),
        'mode'      => env('PAYPAL_MODE', 'sandbox'), // 'sandbox' | 'live'
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'tiktok' => [
        'pixel_id'     => env('TIKTOK_PIXEL_ID'),
        'access_token' => env('TIKTOK_ACCESS_TOKEN'),
        // Second pixel. Loaded in the page head alongside pixel_id, and served
        // server-side too once its own access token is set — the token belongs
        // to the other TikTok account and cannot be shared with the first.
        'pixel_id_2'     => env('TIKTOK_PIXEL_ID_2', 'DA2SIDBC77U281ESJ9V0'),
        'access_token_2' => env('TIKTOK_ACCESS_TOKEN_2'),
        'endpoint'     => env('TIKTOK_API_ENDPOINT', 'https://business-api.tiktok.com/open_api/v1.3/event/track/'),
        // Set TIKTOK_TEST_EVENT_CODE while validating in Events Manager > Test Events.
        // Codes are per pixel, so the second pixel has its own.
        'test_event_code'   => env('TIKTOK_TEST_EVENT_CODE'),
        'test_event_code_2' => env('TIKTOK_TEST_EVENT_CODE_2'),
        'enabled'      => env('TIKTOK_EVENTS_ENABLED', true),
    ],

    // Microsoft Clarity — heatmaps and session recordings. Browser tag only.
    'clarity' => [
        'project_id' => env('CLARITY_PROJECT_ID', 'xyl7ci1v7o'),
    ],

    // Browser pixel (layouts/main, layouts/no-header, event templates) plus the server-side
    // Conversions API twin in App\Services\MetaEventsService (same pixel, same event_ids).
    'meta' => [
        'pixel_id' => env('META_PIXEL_ID', '1675737636873475'),
        // Every fbq event that carries a value must declare the same currency the
        // ad account is billed in, or Meta rejects the conversion.
        'currency' => env('META_CURRENCY', 'USD'),

        // Conversions API (server-side events). Inert until a token is set.
        'capi_enabled' => (bool) env('META_CAPI_ENABLED', true),
        'capi_token' => env('META_CAPI_TOKEN'),
        'test_event_code' => env('META_TEST_EVENT_CODE'),   // set while verifying in Events Manager -> Test Events
        'graph_version' => env('META_GRAPH_VERSION', 'v21.0'),
    ],

];
