<?php

// B8b: order-flow keys only. The rest of the legacy checkout catalogue lands with
// the checkout ticket (B8b deviation 5).
return [
    'shipping_type_unsupported' => 'نوع الشحن المحدد غير مدعوم.',
    'shipping_type_unavailable' => 'نوع الشحن المحدد غير متاح لهذا الطلب.',
    'flow_ambiguous' => 'توجد عدة مسارات نشطة لنوع الشحن هذا. حدد المسار صراحة.',
    'flow_mismatch' => 'المسار المحدد لا ينتمي إلى نوع الشحن المطلوب.',
    'flow_inactive' => 'المسار المحدد غير نشط ولا يمكن استخدامه للطلبات الجديدة.',
    'flow_status_inflight_block' => 'لا يمكن إلغاء تنشيط الحالة :code أثناء وجود طلبات جارية تستخدمها.',
    'flow_statuses_required' => 'يجب أن يحتوي المسار على حالة واحدة على الأقل.',
    'flow_statuses_duplicate' => 'يجب ألا يحتوي المسار على حالات مكررة.',
    'flow_not_configured' => 'لا يوجد مسار طلب نشط معد لنوع الشحن هذا.',
    'status_target_forbidden' => 'غير مصرح لك بنقل الطلبات إلى الحالة :status.',
    'flow_statuses_unknown' => 'واحدة أو أكثر من الحالات غير موجودة.',
    'flow_status_inactive' => 'الحالة :code غير نشطة ولا يمكن إضافتها إلى المسار.',
    'flow_deactivate_last_active' => 'لا يمكن إلغاء تنشيط آخر مسار نشط لنوع الشحن هذا.',
    'flow_input_key_invalid' => 'يجب أن يبدأ مفتاح الإدخال بحرف ويحتوي على أحرف صغيرة وأرقام وشرطات سفلية فقط.',
    'flow_input_type_unsupported' => 'نوع الإدخال غير مدعوم.',
    'flow_input_source_unsupported' => 'مصدر الإدخال غير مدعوم.',
    'flow_input_required_at_invalid' => 'يجب أن يكون required_at إما checkout أو transition:<status>.',
    'flow_input_required_at_unknown_status' => 'يشير required_at إلى حالة غير معروفة.',
    'flow_input_label_required' => 'تسمية الإدخال (en) مطلوبة.',
    'flow_input_key_taken' => 'مفتاح الإدخال هذا موجود بالفعل في المسار.',
    'flow_input_key_duplicate_request' => 'مفتاح إدخال مكرر في نفس الطلب: :key.',
    'flow_input_sort_duplicate_request' => 'ترتيب مكرر في نفس الطلب: :sort_order.',
    'flow_input_sort_taken' => 'هذا الترتيب مستخدم بالفعل في المسار: :sort_order.',
    'flow_input_key_immutable' => 'لا يمكن تغيير مفتاح الإدخال. أنشئ إدخالاً جديداً بدلاً من ذلك.',
    'flow_input_inflight_block' => 'لا يمكن تغيير الإدخال المطلوب :key أثناء وجود طلبات جارية على هذا المسار.',
];
