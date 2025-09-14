<?php

return [
    // السماح بأي موديلات هنا
    'user_types' => [
        // alias => FQCN
        'customer' => App\Models\Customer::class,
//        'driver'   => App\Models\Driver::class,
//        'engineer' => App\Models\Engineer::class,
//        'sales'    => App\Models\Sales::class,
        // 'admin' => App\Models\Admin::class, ... إلخ
    ],

    // المدة بالدقائق وصلاحيات أخرى
    'ttl_minutes' => 10,
    'max_attempts' => 5,
    'resend_cooldown_seconds' => 60,


    'whatsapp' => [
        'token' => env('WHATSAPP_TOKEN'),
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
        'default_region' => env('WHATSAPP_DEFAULT_REGION', 'EG'),
    ],
];