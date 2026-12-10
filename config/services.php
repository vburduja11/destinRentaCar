<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    // Stripe is the only paid outside service. Test mode keys only until launch.
    // Card data never touches our server: we store Stripe IDs, brand, last 4,
    // expiry and funding type only.
    'stripe' => [
        'key' => env('STRIPE_KEY'),
        'secret' => env('STRIPE_SECRET'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
        // Pinned: upgrades are deliberate (Notion I6). Matches stripe-php 23.1.
        'api_version' => env('STRIPE_API_VERSION', '2026-11-18.endive'),
        // Optional card-only payment method configuration (pmc_…) from the Stripe Dashboard.
        'payment_method_configuration' => env('STRIPE_PAYMENT_METHOD_CONFIGURATION'),
        // Deposit holds past 7 days (Stripe "extended authorization") need Stripe to enable it on the
        // account. Off: holds last about 7 days and long trips renew them (rule 6).
        'extended_authorization' => (bool) env('STRIPE_EXTENDED_AUTHORIZATION', false),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
