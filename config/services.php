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

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'digiflazz' => [
        'username' => env('DIGIFLAZZ_USERNAME'),
        'api_key' => env('DIGIFLAZZ_API_KEY'),
        'base_url' => env('DIGIFLAZZ_BASE_URL', 'https://api.digiflazz.com/v1'),
        'testing' => env('DIGIFLAZZ_TESTING', true),
        'check_testing' => env('DIGIFLAZZ_CHECK_TESTING'),
        'ml_check_sku' => env('DIGIFLAZZ_ML_CHECK_SKU', ''),
        'check_cache_ttl' => (int) env('DIGIFLAZZ_CHECK_CACHE_TTL', 86400),
        'auto_sync_seconds' => (int) env('DIGIFLAZZ_AUTO_SYNC_SECONDS', 180),
        'sync_margin_percent' => (float) env('DIGIFLAZZ_SYNC_MARGIN_PERCENT', 10),
        'webhook_secret' => env('DIGIFLAZZ_WEBHOOK_SECRET'),
        'webhook_ips' => env('DIGIFLAZZ_WEBHOOK_IPS', ''),
    ],

    'payment_gateway' => [
        'driver' => env('PAYMENT_GATEWAY_DRIVER', 'shopeepay_qris'),
        'simulator_enabled' => (bool) env('PAYMENT_GATEWAY_SIMULATOR', false),
        'webhook_secret' => env('PAYMENT_GATEWAY_WEBHOOK_SECRET', ''),
    ],

    'dana' => [
        'env' => env('DANA_ENV', 'sandbox'),
        'base_url' => env('DANA_BASE_URL', 'https://api.sandbox.dana.id'),
        'partner_id' => env('DANA_PARTNER_ID', ''),
        'client_secret' => env('DANA_CLIENT_SECRET', ''),
        'merchant_id' => env('DANA_MERCHANT_ID', ''),
        'channel_id' => env('DANA_CHANNEL_ID', '95221'),
        'origin' => env('DANA_ORIGIN', env('APP_URL', 'http://localhost:8000')),
        'public_base_url' => env('DANA_PUBLIC_BASE_URL', env('APP_URL', 'http://localhost:8000')),
        'private_key' => env('DANA_PRIVATE_KEY', ''),
        'merchant_public_key' => env('DANA_MERCHANT_PUBLIC_KEY', ''),
        'public_key' => env('DANA_PUBLIC_KEY', ''),
        'create_order_path' => env('DANA_CREATE_ORDER_PATH', '/payment-gateway/v1.0/debit/payment-host-to-host.htm'),
    ],

    'shopeepay' => [
        'token' => env('SHOPEEPAY_TOKEN', ''),
        'merchant_id' => (int) env('SHOPEEPAY_MERCHANT_ID', 0),
        'store_id' => (int) env('SHOPEEPAY_STORE_ID', 0),
        'qris_static' => env('SHOPEEPAY_QRIS_STATIC', ''),
        'detector_url' => env('SHOPEEPAY_DETECTOR_URL', ''),
        'detector_api_key' => env('SHOPEEPAY_DETECTOR_API_KEY', ''),
        'expires_minutes' => (int) env('SHOPEEPAY_QRIS_EXPIRES_MINUTES', 15),
    ],

    'fonnte' => [
        'token' => env('FONNTE_TOKEN', ''),
        'base_url' => env('FONNTE_BASE_URL', 'https://api.fonnte.com'),
        'country_code' => env('FONNTE_COUNTRY_CODE', '62'),
    ],

    'turnstile' => [
        'site_key' => env('TURNSTILE_SITE_KEY', ''),
        'secret_key' => env('TURNSTILE_SECRET_KEY', ''),
        'verify_url' => env('TURNSTILE_VERIFY_URL', 'https://challenges.cloudflare.com/turnstile/v0/siteverify'),
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID', ''),
        'client_secret' => env('GOOGLE_CLIENT_SECRET', ''),
        'redirect' => env('GOOGLE_REDIRECT_URI', ''),
    ],

    'wallet' => [
        'min_deposit' => (int) env('WALLET_MIN_DEPOSIT', 10000),
        'max_deposit' => (int) env('WALLET_MAX_DEPOSIT', 10000000),
        'gift_card_max_attempts' => (int) env('WALLET_GIFT_CARD_MAX_ATTEMPTS', 5),
        'gift_card_lock_minutes' => (int) env('WALLET_GIFT_CARD_LOCK_MINUTES', 15),
        'manual_accounts' => [
            'BCA' => [
                'bank' => 'BCA',
                'account_number' => env('WALLET_BANK_BCA_NUMBER', '1234567890'),
                'account_name' => env('WALLET_BANK_BCA_NAME', 'TOMSKYSHOP OFFICIAL'),
            ],
            'MANDIRI' => [
                'bank' => 'MANDIRI',
                'account_number' => env('WALLET_BANK_MANDIRI_NUMBER', '1370012345678'),
                'account_name' => env('WALLET_BANK_MANDIRI_NAME', 'TOMSKYSHOP OFFICIAL'),
            ],
            'BRI' => [
                'bank' => 'BRI',
                'account_number' => env('WALLET_BANK_BRI_NUMBER', '001201001234567'),
                'account_name' => env('WALLET_BANK_BRI_NAME', 'TOMSKYSHOP OFFICIAL'),
            ],
            'BNI' => [
                'bank' => 'BNI',
                'account_number' => env('WALLET_BANK_BNI_NUMBER', '0123456789'),
                'account_name' => env('WALLET_BANK_BNI_NAME', 'TOMSKYSHOP OFFICIAL'),
            ],
        ],
    ],

];
