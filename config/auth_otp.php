<?php

return [
    /*
    |--------------------------------------------------------------------------
    | OTP Configuration
    |--------------------------------------------------------------------------
    */

    // مدة صلاحية رمز OTP بالدقائق
    'ttl_minutes' => env('OTP_TTL_MINUTES', 10),

    // الحد الأقصى لمحاولات إدخال الرمز الخاطئ
    'max_attempts' => env('OTP_MAX_ATTEMPTS', 5),

    // مدة الانتظار بين طلبات إرسال الرمز بالثواني
    'resend_cooldown_seconds' => env('OTP_RESEND_COOLDOWN', 60),

    /*
    |--------------------------------------------------------------------------
    | WhatsApp Configuration
    |--------------------------------------------------------------------------
    */
    'whatsapp' => [
        // مزود خدمة WhatsApp (sendsnefru أو facebook)
        'provider' => env('WHATSAPP_PROVIDER', 'sendsnefru'),

        // إعدادات Facebook WhatsApp Business API
        'token' => env('WHATSAPP_TOKEN'),
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),

        // المنطقة الافتراضية لأرقام الهاتف
        'default_region' => env('PHONE_REGION', 'EG'),
    ],

    /*
    |--------------------------------------------------------------------------
    | User Types Configuration
    |--------------------------------------------------------------------------
    | خريطة تربط بين الاسم المختصر للمستخدم وكلاس الموديل الخاص به
    */
    'user_types' => [
        'customer' => \App\Models\Employee::class,
        'engineer' => \App\Models\Employee::class,
        'seller' => \App\Models\Employee::class,
        'stocker' => \App\Models\Employee::class,
        'delivery' => \App\Models\Employee::class,
        'exhibition' => \App\Models\Employee::class,
        'employee' => \App\Models\Employee::class,
    ],
];
