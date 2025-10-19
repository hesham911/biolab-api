<?php

return [
    'attributes' => [
        // Customer
        'name'       => 'الاسم',
        'email'      => 'البريد الإلكتروني',
        'password'   => 'كلمة المرور',
        'is_active'  => 'الحالة',

        // Phones (array or single)
        'phones'                   => 'الهواتف',
        'phones.*.id'              => 'معرّف الهاتف',
        'phones.*.number'          => 'رقم الهاتف',
        'phones.*.country_code'    => 'رمز الدولة',
        'phones.*.type'            => 'نوع الهاتف',
        'phones.*.is_primary'      => 'الهاتف الأساسي',

        'phone'                    => 'الهاتف',
        'phone.id'                 => 'معرّف الهاتف',
        'phone.number'             => 'رقم الهاتف',
        'phone.country_code'       => 'رمز الدولة',
        'phone.type'               => 'نوع الهاتف',
        'phone.is_primary'         => 'الهاتف الأساسي',
    ],

    'responses' => [
        'create'             => 'تم إنشاء المندوب المبيعات بنجاح.',
        'update'             => 'تم تحديث المندوب المبيعات بنجاح.',
        'delete'             => 'تم حذف المندوب المبيعات بنجاح.',
        'index'              => 'تم جلب بيانات المندوب المبيعات بنجاح.',
        'show'               => 'تم جلب بيانات المندوب المبيعات بنجاح.',
        'un-send-password'   => 'فشل إرسال كلمة المرور إلى المندوب المبيعات.',
        'send-password'      => 'تم إرسال كلمة المرور إلى المندوب المبيعات بنجاح.',
    ],

    'mail'       => [
        'subject'       => 'تفاصيل حسابك',
    ],

    'validation' => [
        // name
        'name.required' => 'حقل الاسم مطلوب.',
        'name.string'   => 'يجب أن يكون الاسم نصًا.',
        'name.max'      => 'يجب ألا يتجاوز الاسم :max حرفًا.',

        // email
        'email.required' => 'حقل البريد الإلكتروني مطلوب.',
        'email.email'    => 'تنسيق البريد الإلكتروني غير صحيح.',
        'email.max'      => 'يجب ألا يتجاوز البريد الإلكتروني :max حرفًا.',
        'email.unique'   => 'البريد الإلكتروني مستخدم بالفعل.',

        // password
        'password.required' => 'حقل كلمة المرور مطلوب.',
        'password.string'   => 'يجب أن تكون كلمة المرور نصًا.',
        'password.min'      => 'يجب ألا تقل كلمة المرور عن :min حرفًا.',

        // is_active
        'is_active.boolean' => 'يجب أن تكون الحالة صحيحة أو خاطئة.',

        // phones (array)
        'phones.array'                 => 'يجب أن يكون حقل الهواتف مصفوفة.',
        'phones.required'              => 'يجب إدخال هاتف واحد على الأقل.',
        'phones.*.number.required'     => 'رقم الهاتف مطلوب عند وجود الهواتف.',
        'phones.*.number.string'       => 'يجب أن يكون رقم الهاتف نصًا.',
        'phones.*.number.max'          => 'يجب ألا يتجاوز رقم الهاتف :max حرفًا.',
        'phones.*.country_code.string' => 'يجب أن يكون رمز الدولة نصًا.',
        'phones.*.country_code.max'    => 'يجب ألا يتجاوز رمز الدولة :max حرفًا.',
        'phones.*.type.in'             => 'نوع الهاتف المحدد غير صالح.',
        'phones.*.is_primary.boolean'  => 'يجب أن يكون الهاتف الأساسي قيمة منطقية (true أو false).',

        // single phone
        'phone.array'                  => 'يجب أن يكون حقل الهاتف مصفوفة.',
        'phone.number.required'        => 'رقم الهاتف مطلوب.',
        'phone.number.string'          => 'يجب أن يكون رقم الهاتف نصًا.',
        'phone.number.max'             => 'يجب ألا يتجاوز رقم الهاتف :max حرفًا.',
        'phone.country_code.string'    => 'يجب أن يكون رمز الدولة نصًا.',
        'phone.country_code.max'       => 'يجب ألا يتجاوز رمز الدولة :max حرفًا.',
        'phone.type.in'                => 'نوع الهاتف المحدد غير صالح.',
        'phone.is_primary.boolean'     => 'يجب أن يكون الهاتف الأساسي قيمة منطقية.',
    ],
];
