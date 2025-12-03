<?php
return [
    'attributes' => [
        // Organization
        'name_en'   => 'الاسم بالإنجليزية',
        'name_ar'   => 'الاسم بالعربية',
        'type_id'   => 'نوع المؤسسة',
        'is_active' => 'الحالة',
        'website'   => 'الموقع الإلكتروني',

        // Branches
        'branches'                   => 'الفروع',
        'branches.*.id'              => 'معرّف الفرع',
        'branches.*.delete'          => 'حذف الفرع',
        'branches.*.name_en'         => 'اسم الفرع بالإنجليزية',
        'branches.*.name_ar'         => 'اسم الفرع بالعربية',
        'branches.*.address_en'      => 'عنوان الفرع بالإنجليزية',
        'branches.*.address_ar'      => 'عنوان الفرع بالعربية',
        'branches.*.latitude'        => 'خط العرض',
        'branches.*.longitude'       => 'خط الطول',
        'branches.*.city_id'         => 'المدينة',
        'branches.*.state_id'        => 'المحافظة',
        'branches.*.country_id'      => 'الدولة',
        'branches.*.is_active'       => 'حالة الفرع',

        // Manager (Owner customer payload)
        'manager'                    => 'بيانات المدير',
        'manager.name'               => 'اسم المدير',
        'manager.email'              => 'بريد المدير',
        'manager.phones'             => 'هواتف المدير',
        'manager.phones.*.id'        => 'معرّف الهاتف',
        'manager.phones.*.delete'    => 'حذف الهاتف',
        'manager.phones.*.number'    => 'رقم الهاتف',
        'manager.phones.*.country_code' => 'كود الدولة',
        'manager.phones.*.type'      => 'نوع الهاتف',
        'manager.phones.*.is_primary'=> 'الهاتف الأساسي',
    ],

    'responses' => [
        'create' => 'تم إنشاء المؤسسة بنجاح.',
        'update' => 'تم تحديث المؤسسة بنجاح.',
        'delete' => 'تم حذف المؤسسة بنجاح.',
        'index'  => 'تم جلب قائمة المؤسسات بنجاح.',
        'show'   => 'تم جلب بيانات المؤسسة بنجاح.',
    ],

    'allTypes' => 'جميع الأنواع',
    'allBranches' => 'جميع الفروع',
    'biolabBranch' => 'فرع بيولاب',

    'validation' => [
        // Organization fields
        'name_en.required' => 'الاسم بالإنجليزية مطلوب.',
        'name_en.string'   => 'الاسم بالإنجليزية يجب أن يكون نصًا.',
        'name_en.regex'    => 'الاسم بالإنجليزية يجب أن يحتوي على حروف ومسافات فقط.',
        'name_en.max'      => 'الاسم بالإنجليزية يجب ألا يزيد عن :max حرفًا.',

        'name_ar.required' => 'الاسم بالعربية مطلوب.',
        'name_ar.string'   => 'الاسم بالعربية يجب أن يكون نصًا.',
        'name_ar.max'      => 'الاسم بالعربية يجب ألا يزيد عن :max حرفًا.',

        'type_id.required' => 'نوع المؤسسة مطلوب.',
        'type_id.integer'  => 'نوع المؤسسة يجب أن يكون رقمًا صحيحًا.',
        'type_id.exists'   => 'نوع المؤسسة المحدد غير موجود.',

        'is_active.boolean' => 'قيمة الحالة يجب أن تكون صحيحة أو خاطئة.',
        'website.url'       => 'رابط الموقع الإلكتروني غير صالح.',

        // Branches array (رسائل موجّهة)
        'branches.required' => 'يجب إضافة فرع واحد على الأقل.',
        'branches.array'    => 'قائمة الفروع غير صالحة.',
        'branches.min'      => 'يجب إضافة فرع واحد على الأقل.',
        'branch_not_found'  => 'الفرع المطلوب غير موجود.',
        'branch_create_fields_required' => 'اسم الفرع بالعربية والإنجليزية والمدينة مطلوبة عند إنشاء فرع جديد.',

        // Per-branch
        'city_required'            => 'المدينة مطلوبة.',
        'city_not_found'           => 'المدينة غير موجودة.',
        'lat_lng_pair_required'    => 'يجب إدخال خط العرض وخط الطول معًا أو تركهما معًا.',

        'branch_name_en_required'  => 'اسم الفرع بالإنجليزية مطلوب.',
        'branch_name_ar_required'  => 'اسم الفرع بالعربية مطلوب.',

        // Manager (owner)
        'manager_name_required'    => 'اسم المدير مطلوب عند إدخال بيانات المدير.',
        'manager_email_required'   => 'بريد المدير مطلوب عند إدخال بيانات المدير.',
        'manager.email.unique' => 'بريد المدير مستخدم بالفعل.',
        'manager_name_invalid'     => 'اسم المدير غير صالح.',
    ],
];
