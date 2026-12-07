<?php

/*
|--------------------------------------------------------------------------
| Coupon distribution — customer discovery knobs
|--------------------------------------------------------------------------
|
| Legacy config/coupon-distribution.php also carried the RabbitMQ fan-out
| settings (chunk sizes, outbox batches, retry policy, delays, retention).
| That backbone is not part of this port; only the discovery knobs the
| storefront reads are kept, with the same names and defaults.
|
*/

return [

    // Customer discovery cache TTL (seconds), scoped per user + tree version.
    'available_cache_ttl' => (int) env('COUPON_AVAILABLE_CACHE_TTL', 60),

    // Page size default for GET coupons/available.
    'available_default_limit' => (int) env('COUPON_AVAILABLE_DEFAULT_LIMIT', 15),

    // Hard ceiling for the requested page size.
    'available_max_limit' => (int) env('COUPON_AVAILABLE_MAX_LIMIT', 50),

];
