<?php
return [
    // اسم الفرع الافتراضي لو مش لاقيين عنوان
    'default_branch_name_ar' => 'الفرع الرئيسي',
    'default_branch_name_en' => 'Head Office',

    // Target country for legacy data (Yemen = 248)
    'target_country_id'   => env('IMPORT_TARGET_COUNTRY_ID', 248), // Yemen
    
    // Fallback IDs (استخدم IDs الموجودة فعلاً عندك)
    'fallback_country_id' => env('IMPORT_FALLBACK_COUNTRY_ID', 248), // Yemen
    'fallback_state_id'   => env('IMPORT_FALLBACK_STATE_ID', 4960),  // Aden Governorate
    'fallback_city_id'    => env('IMPORT_FALLBACK_CITY_ID', 150195), // Aden

    // City synonyms and mappings for Yemen
    'city_synonyms' => [
        // Aden variants
        'Aden' => ['Aden', 'عدن', 'Adn'],
        
        // Mukalla variants
        'Al Mukalla' => ['Mukalla', 'Al Mukalla', 'المكلا', 'Al-Mukalla', 'Almukalla'],
        
        // Sanaa variants
        'Sanaa' => ['Sanaa', 'Sana\'a', 'صنعاء', 'Sana', 'Sanaa City'],
        
        // Sayun/Seiyun variants
        'Sayun' => ['Sayun', 'Seiyun', 'سيئون', 'Saywun'],
    ],

    // Branch-to-city direct mappings
    'branch_city_map' => [
        1 => ['city_id' => 150195, 'name' => 'Aden'],      // Aden Branch
        2 => ['city_id' => 150354, 'name' => 'Sayun'],     // Seiyun Branch
        3 => ['city_id' => 150333, 'name' => 'Al Mukalla'], // Mukalla Branch
        4 => ['city_id' => 150485, 'name' => 'Sanaa'],     // Sanaa Branch
    ],

    // Area overrides for special cases
    'area_city_overrides' => [
        // Example: 'sanfor' area maps to Aden
        75 => ['city_id' => 150195, 'name' => 'Aden'],  // sanfor → Aden (Branch 6)
        83 => ['city_id' => 150195, 'name' => 'Aden'],  // g → Aden (Branch 6)
    ],

    // محاولة مطابقة cities بالاسم (ar_name أو ar_name_en) من areas_branch
    'city_name_match_strategy' => 'exact', // exact | ilike

    // اسم Organization (ID) الخاص بالشركة اللي هتحط تحتها فروع الشركة القديمة
    // بنمرّره من الكوماند كـ --company-org-id؛ ولو مش متوفر نستخدم ده
    'company_org_id' => env('IMPORT_COMPANY_ORG_ID', 1),

    // حجم الدُفعة
    'chunk' => 1000,

    // Account generation settings
    'email_domain' => env('IMPORT_EMAIL_DOMAIN', 'biolab.local'),
    'password_length' => env('IMPORT_PASSWORD_LENGTH', 12),
    'default_country_code' => env('IMPORT_DEFAULT_COUNTRY_CODE', '+20'),
];