<?php

return [
    'limits' => [
        'max_kb'     => (int) env('MEDIA_MAX_KB', 4096),   // 4MB
        'max_width'  => (int) env('MEDIA_MAX_WIDTH', 2000),
        'max_height' => (int) env('MEDIA_MAX_HEIGHT', 2000),
    ],

    'mime_types' => ['image/jpeg','image/png','image/webp','image/avif'],

    // إعدادات المعالجة/الحفظ في الخدمة
    'processing' => [
        'upload_max_width' => (int) env('MEDIA_UPLOAD_MAX_WIDTH', 2000),
        'force_webp'       => (bool) env('MEDIA_FORCE_WEBP', false),
    ],
];
