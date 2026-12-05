<?php

// Parity port of the admin login and contact_message keys of legacy resources/lang/en/notifications.php (lines 135-138).
// The rest of that file belongs to the Notifications module.

return [

    'admin' => [
        'contact_message' => [
            'title' => 'New contact message',
            'body' => 'A new contact message was received from :customer_name.',
        ],
        'login' => [
            'title' => 'Admin login',
            'body' => ':admin_name just logged in.',
        ],
    ],

    'coupon' => [
        'assigned' => [
            'title' => 'Coupon assigned to you',
            'body' => 'The coupon :coupon_code has been assigned to your account.',
        ],
    ],
    'review' => [
        'approved' => [
            'title' => 'Review approved',
            'body' => 'Your review for :product_name has been approved and is now visible.',
        ],
        'rejected' => [
            'title' => 'Review not approved',
            'body' => 'Your review for :product_name could not be approved at this time.',
        ],
    ],

];
