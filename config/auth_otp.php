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
        'provider' => env('OTP_WA_PROVIDER', 'sendsnefru'),

        // المنطقة الافتراضية لأرقام الهاتف
        'default_region' => env('OTP_WA_DEFAULT_REGION', 'EG'),
    ],
];
