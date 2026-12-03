<?php

// Parity port of the keys of legacy packages/marvel/config/shop.php (lines 33-41, 58) that constants.php reads.
return [
    'app_notice_domain' => '',

    'dummy_data_path' => env('DUMMY_DATA_PATH', 'chawkbazar'),

    'default_language' => env('DEFAULT_LANGUAGE', 'en'),

    'translation_enabled' => env('TRANSLATION_ENABLED', true),

    'default_currency' => env('DEFAULT_CURRENCY', 'USD'),

    'active_payment_gateway' => env('ACTIVE_PAYMENT_GATEWAY', 'stripe'),

    // Parity port of legacy packages/marvel/config/shop.php lines 50-56 (social login redirect + code TTL).
    'social_login' => [
        'frontend_url' => env('SOCIAL_LOGIN_FRONTEND_URL', env('SHOP_URL')),
        // Optional per-provider override of the post-login redirect base
        // (must be a trusted deployment domain, never a request-supplied URL).
        'google_frontend_url' => env('GOOGLE_FRONTEND_REDIRECT_URL'),
        'code_ttl_minutes' => (int) env('SOCIAL_LOGIN_CODE_TTL_MINUTES', 10),
    ],
];
