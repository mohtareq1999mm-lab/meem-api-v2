<?php

// Parity port of the admin login and contact_message keys of legacy resources/lang/ar/notifications.php (lines 135-138).
// The rest of that file belongs to the Notifications module.

return [

    'admin' => [
        'contact_message' => [
            'title' => 'رسالة تواصل جديدة',
            'body' => 'تم استلام رسالة تواصل جديدة من :customer_name.',
        ],
        'login' => [
            'title' => 'تسجيل دخول المشرف',
            'body' => 'قام :admin_name بتسجيل الدخول للتو.',
        ],
    ],

    'coupon' => [
        'assigned' => [
            'title' => 'تم إسناد قسيمة إليك',
            'body' => 'تم إسناد القسيمة :coupon_code إلى حسابك.',
        ],
    ],
    'review' => [
        'approved' => [
            'title' => 'تمت الموافقة على التقييم',
            'body' => 'تمت الموافقة على تقييمك لـ :product_name وهو ظاهر الآن.',
        ],
        'rejected' => [
            'title' => 'لم يتم اعتماد التقييم',
            'body' => 'تعذر اعتماد تقييمك لـ :product_name في الوقت الحالي.',
        ],
    ],

];
