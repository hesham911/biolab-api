<?php

return [
    'messages' => [
        'assign_success' => 'تم تحويل الطلب للمهندس بنجاح',
    ],
    'authorization' => [
        'engineer_not_assigned' => 'يمكن للمهندس المكلّف بهذه التذكرة فقط إضافة التوقيعات.',
        'customer_not_owner' => 'هذه التذكرة غير تابعة لحساب العميل الخاص بك.',
    ],
    'validation' => [
        'visit_ticket_mismatch' => 'الزيارة المحددة غير مرتبطة بهذه التذكرة.',
        'engineer_name_required_with' => 'اسم المهندس مطلوب عند إرفاق توقيع المهندس.',
        'engineer_signature_required_with' => 'توقيع المهندس مطلوب عند إدخال اسم المهندس.',
        'customer_name_required_with' => 'اسم العميل مطلوب عند إرفاق توقيع العميل.',
        'customer_signature_required_with' => 'توقيع العميل مطلوب عند إدخال اسم العميل.',
        'at_least_one_signature_pair' => 'يجب إرسال زوج توقيع مكتمل واحد على الأقل (الاسم والتوقيع).',
    ],
    'report' => [
        'pending_signatures' => [
            'both' => 'في انتظار توقيع المهندس والعميل',
            'engineer' => 'في انتظار توقيع المهندس',
            'customer' => 'في انتظار توقيع العميل',
        ],
        'pdf_regeneration_failed' => 'تم حفظ التوقيع وتحديث حالة التذكرة. تعذّر تحديث تقرير PDF الآن؛ وسيُعاد توليده تلقائيًا عند فتح التقرير في المرة القادمة. لا تُعد إرسال التوقيع.',
    ],
];
