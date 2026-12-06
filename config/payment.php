<?php

// Parity port of the timeout keys of legacy config/payment.php (lines 1-7). The gateway block
// (myfatoorah / stripe / paypal / tap / tabby / tamara) lands with the payment ticket: the owner's
// decision on porting the gateway stack is still open, and none of those classes exist in v2 yet.
return [
    'default_gateway' => env('DEFAULT_PAYMENT_GATEWAY', 'myfatoorah'),
    'default_currency' => env('DEFAULT_CURRENCY', 'KWD'),
    'order_timeout_hours' => env('ORDER_TIMEOUT_HOURS', 24),
    'cod_order_timeout_hours' => env('COD_ORDER_TIMEOUT_HOURS', 24 * 7),
];
