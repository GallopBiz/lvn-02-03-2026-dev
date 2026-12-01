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

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme' => 'https',
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'razorpay' => [
        'mode' => env('RAZORPAY_MODE', 'live'), // 'live' or 'test'
        'enabled' => env('RAZORPAY_ENABLED', true),
        // Legacy fallbacks
        'key' => env('RAZORPAY_LIVE_KEY', env('RAZORPAY_KEY', 'rzp_live_83HaVBhlz35Pwg')),
        'secret' => env('RAZORPAY_LIVE_SECRET', env('RAZORPAY_SECRET', '81113lplAmdz5GLlAWnKzirA')),
        'webhook_secret' => env('RAZORPAY_LIVE_WEBHOOK_SECRET', env('RAZORPAY_WEBHOOK_SECRET', '')),
        'live' => [
            'key' => env('RAZORPAY_LIVE_KEY', env('RAZORPAY_KEY', 'rzp_live_83HaVBhlz35Pwg')),
            'secret' => env('RAZORPAY_LIVE_SECRET', env('RAZORPAY_SECRET', '81113lplAmdz5GLlAWnKzirA')),
            'webhook_secret' => env('RAZORPAY_LIVE_WEBHOOK_SECRET', env('RAZORPAY_WEBHOOK_SECRET', '')),
        ],
        'test' => [
            'key' => env('RAZORPAY_TEST_KEY', 'rzp_test_JOC0wRKpLH1cVW'),
            'secret' => env('RAZORPAY_TEST_SECRET', '9EzSlxvJbTyQ2Hg0Us5ZX4VD'),
            'webhook_secret' => env('RAZORPAY_TEST_WEBHOOK_SECRET', ''),
        ],
    ],

];
