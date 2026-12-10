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

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'meta' => [
        'app_secret' => env('CN_META_APP_SECRET'),
        'verify_token' => env('CN_META_VERIFY_TOKEN'),
        'page_access_token' => env('CN_META_PAGE_ACCESS_TOKEN'),
    ],

    'bridge' => [
        'hmac_secret' => env('CN_BRIDGE_HMAC_SECRET'),
    ],

    'woocommerce' => [
        'url' => env('CN_WC_STORE_URL'),
        'consumer_key' => env('CN_WC_CONSUMER_KEY'),
        'consumer_secret' => env('CN_WC_CONSUMER_SECRET'),
    ],

];
