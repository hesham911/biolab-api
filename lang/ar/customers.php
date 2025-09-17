<?php

return [
    'attributes' => [
        // Customer
        'name'       => 'الاسم',
        'email'      => 'البريد الإلكتروني',
        'password'   => 'كلمة المرور',
        'is_active'  => 'الحالة',

        // Phones (array or single)
        'phones'                   => 'أرقام الهاتف',
        'phones.*.id'              => 'معرّف الهاتف',
        'phones.*.number'          => 'رقم الهاتف',
        'phones.*.country_code'    => 'كود الدولة',
        'phones.*.type'            => 'نوع الهاتف',
        'phones.*.is_primary'      => 'الهاتف الأساسي',

        'phone'                    => 'الهاتف',
        'phone.id'                 => 'معرّف الهاتف',
        'phone.number'             => 'رقم الهاتف',
        'phone.country_code'       => 'كود الدولة',
        'phone.type'               => 'نوع الهاتف',
        'phone.is_primary'         => 'الهاتف الأساسي',
    ],

    'responses' => [
        'create'             => 'تم إنشاء العميل بنجاح.',
        'update'             => 'تم تحديث بيانات العميل بنجاح.',
        'delete'             => 'تم حذف العميل بنجاح.',
        'index'              => 'تم جلب قائمة العملاء بنجاح.',
        'show'               => 'تم جلب بيانات العميل بنجاح.',
        'un-send-password'   => 'فشل ارسال كلمة السر للعميل',
        'send-password'      => 'نجح ارسال كلمة السر للعميل',
    ],

    'mail'       => [
        'subject' => 'تفاصيل الحساب الخاص بك بايولاب'
    ],

    'validation' => [
        // name
        'name.required' => 'الاسم مطلوب.',
        'name.string'   => 'الاسم يجب أن يكون نصًا.',
        'name.max'      => 'الاسم يجب ألا يزيد عن :max حرفًا.',

        // email
        'email.required' => 'البريد الإلكتروني مطلوب.',
        'email.email'    => 'صيغة البريد الإلكتروني غير صحيحة.',
        'email.max'      => 'البريد الإلكتروني يجب ألا يزيد عن :max حرفًا.',
        'email.unique'   => 'هذا البريد الإلكتروني مستخدم بالفعل.',

        // password
        'password.required' => 'كلمة المرور مطلوبة.',
        'password.string'   => 'كلمة المرور يجب أن تكون نصًا.',
        'password.min'      => 'كلمة المرور يجب ألا تقل عن :min أحرف.',

        // is_active
        'is_active.boolean' => 'قيمة الحالة يجب أن تكون صحيحة أو خاطئة.',

        // phones (array)
        'phones.array'                 => 'قائمة أرقام الهاتف غير صالحة.',
        'phones.required'              => 'يجب إدخال أرقام الهاتف.',
        'phones.*.number.required'     => 'رقم الهاتف مطلوب عند إدخال قائمة الهواتف.',
        'phones.*.number.string'       => 'رقم الهاتف يجب أن يكون نصًا.',
        'phones.*.number.max'          => 'رقم الهاتف يجب ألا يزيد عن :max حرفًا.',
        'phones.*.country_code.string' => 'كود الدولة يجب أن يكون نصًا.',
        'phones.*.country_code.max'    => 'كود الدولة يجب ألا يزيد عن :max أحرف.',
        'phones.*.type.in'             => 'نوع الهاتف المحدد غير صالح.',
        'phones.*.is_primary.boolean'  => 'الهاتف الأساسي يجب أن يكون قيمة منطقية.',

        // single phone (لو بتستخدم phone بدل phones)
        'phone.array'                  => 'بيانات الهاتف غير صالحة.',
        'phone.number.required'        => 'رقم الهاتف مطلوب.',
        'phone.number.string'          => 'رقم الهاتف يجب أن يكون نصًا.',
        'phone.number.max'             => 'رقم الهاتف يجب ألا يزيد عن :max حرفًا.',
        'phone.country_code.string'    => 'كود الدولة يجب أن يكون نصًا.',
        'phone.country_code.max'       => 'كود الدولة يجب ألا يزيد عن :max أحرف.',
        'phone.type.in'                => 'نوع الهاتف المحدد غير صالح.',
        'phone.is_primary.boolean'     => 'الهاتف الأساسي يجب أن يكون قيمة منطقية.',
    ],
];
