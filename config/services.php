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

    'payments' => [
    'default' => env('PAYMENT_PROVIDER', 'mockpay'),

    'providers' => [
        'mockpay' => [
    'enabled' => env('MOCKPAY_ENABLED', true),

    'base_url' => env('MOCKPAY_BASE_URL', 'http://172.31.144.1:9000/api/v1'),

    'callback_url' => env('MOCKPAY_CALLBACK_URL'),

    'timeout' => (int) env(
        'MOCKPAY_TIMEOUT',
        30
    ),

    'connect_timeout' => (int) env(
        'MOCKPAY_CONNECT_TIMEOUT',
        10
    ),
],


        'azampay' => [
    'enabled' => env('AZAMPAY_ENABLED', false),

    'sandbox' => env('AZAMPAY_SANDBOX', false),

    'auth_url' => env(
        'AZAMPAY_AUTH_URL',
        'https://authenticator-sandbox.azampay.co.tz'
    ),

    'api_url' => env(
        'AZAMPAY_API_URL',
        'https://sandbox.azampay.co.tz'
    ),

    'app_name' => env('AZAMPAY_APP_NAME'),

    'client_id' => env('AZAMPAY_CLIENT_ID'),

    'client_secret' => env('AZAMPAY_CLIENT_SECRET'),

    'timeout' => (int) env(
        'AZAMPAY_TIMEOUT',
        30
    ),

    'connect_timeout' => (int) env(
        'AZAMPAY_CONNECT_TIMEOUT',
        10
    ),
],

        'clickpesa' => [
            'enabled' => env('CLICKPESA_ENABLED', false),

            'base_url' => env('CLICKPESA_BASE_URL'),

            'api_key' => env('CLICKPESA_API_KEY'),

            'timeout' => (int) env(
                'CLICKPESA_TIMEOUT',
                30
            ),
        ],

        'selcom' => [
            'enabled' => env('SELCOM_ENABLED', false),

            'base_url' => env('SELCOM_BASE_URL'),

            'api_key' => env('SELCOM_API_KEY'),

            'api_secret' => env('SELCOM_API_SECRET'),

            'timeout' => (int) env(
                'SELCOM_TIMEOUT',
                30
            ),
        ],
    ],
],

];
