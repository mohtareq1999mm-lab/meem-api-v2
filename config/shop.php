<?php

// Parity port of the keys of legacy packages/marvel/config/shop.php (lines 33-41, 58) that constants.php reads.
return [
    'app_notice_domain' => '',

    'dummy_data_path' => env('DUMMY_DATA_PATH', 'chawkbazar'),

    'default_language' => env('DEFAULT_LANGUAGE', 'en'),

    'translation_enabled' => env('TRANSLATION_ENABLED', true),

    'default_currency' => env('DEFAULT_CURRENCY', 'USD'),

    'active_payment_gateway' => env('ACTIVE_PAYMENT_GATEWAY', 'stripe'),
];
