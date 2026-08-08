<?php

return [
    'source' => ['seller' => 'المبيعات', 'dashboard' => 'الفرع'],
    'type' => [
        'biolab' => 'فرع بايولاب',
        'exhibition' => 'معرض',
    ],
    'status' => [
        'new' => 'جديد',
        'to_exhibition' => 'في المعرض',
        'to_store' => 'في المخزن',
        'to_delivery' => 'جاهز للتوصيل',
        'out_for_delivery' => 'خرج للتوصيل',
        'delivered' => 'تم التوصيل',
        'delivery_failed' => 'فشل التوصيل',
        'on_hold' => 'متوقف',
        'cancelled' => 'ملغي',
    ],
    'delivery_failure_reason' => [
        'customer_unavailable' => 'العميل غير متواجد',
        'customer_refused' => 'العميل رفض استلام الطلب',
        'wrong_address' => 'العنوان غير صحيح',
        'unreachable' => 'تعذر الوصول إلى العميل',
        'other' => 'أخرى',
    ],
    'responses' => [
        'invalid_start_delivery' => 'لا يمكن بدء توصيل هذا الطلب في حالته الحالية.',
        'invalid_complete_delivery' => 'لا يمكن إتمام التوصيل إلا أثناء خروج الطلب للتوصيل.',
        'invalid_fail_delivery' => 'لا يمكن تسجيل فشل التوصيل إلا أثناء خروج الطلب للتوصيل.',
    ],
];
