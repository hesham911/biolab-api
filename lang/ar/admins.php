<?php

return [
    'attributes' => [
        'name' => 'الاسم',
        'email' => 'البريد الإلكتروني',
        'username' => 'اسم المستخدم',
        'type' => 'نوع المشرف',
        'role' => 'الوظيفه',
        'image' => 'الصورة',
        'branches' => 'الفروع',
        'branches.*' => 'الفرع',
        'branch_id' => 'الفرع',

        'phones' => 'أرقام الهاتف',
        'phones.*.id' => 'معرّف الهاتف',
        'phones.*.number' => 'رقم الهاتف',
        'phones.*.country_code' => 'كود الدولة',
        'phones.*.type' => 'نوع الهاتف',
        'phones.*.is_primary' => 'الهاتف الأساسي',

        'phone' => 'الهاتف',
        'phone.id' => 'معرّف الهاتف',
        'phone.number' => 'رقم الهاتف',
        'phone.country_code' => 'كود الدولة',
        'phone.type' => 'نوع الهاتف',
        'phone.is_primary' => 'الهاتف الأساسي',
    ],

    'responses' => [
        'create' => 'تم إنشاء المستخدم الإداري بنجاح.',
        'update' => 'تم تحديث المستخدم الإداري بنجاح.',
        'delete' => 'تم حذف المستخدم الإداري بنجاح.',
        'index' => 'تم جلب قائمة المستخدمين الإداريين بنجاح.',
        'show' => 'تم جلب بيانات المستخدم الإداري بنجاح.',
        'un-send-password' => 'فشل ارسال كلمة السر للمستخدم',
        'send-password' => 'نجح ارسال كلمة السر للمستخدم',
        'branch_selected' => 'تم تحديد الفرع الحالي بنجاح.',
        'not_branch_admin' => 'هذه العملية متاحة فقط لمشرفي الفروع.',
    ],

    'mail' => [
        'subject' => 'تفاصيل الحساب الخاص بك بايولاب',
    ],

    'validation' => [
        'name.required' => 'الاسم مطلوب.',
        'name.string' => 'الاسم يجب أن يكون نصًا.',
        'name.max' => 'الاسم يجب ألا يزيد عن :max حرفًا.',
        'email.required' => 'البريد الاكتروني مطلوب',
        'email.email' => 'البريد الإلكتروني يجب ان يكون صالحا',
        'email.unique' => 'البريد الإلكتروني مسجل من قبل',
        'username.required' => 'اسم المستخدم مطلوب.',
        'username.string' => 'اسم المستخدم يجب أن يكون نصًا.',
        'username.unique' => 'اسم المستخدم مسجل من قبل.',
        'type.required' => 'نوع المشرف مطلوب.',
        'type.string' => 'نوع المشرف يجب أن يكون نصًا.',
        'type.in' => 'نوع المشرف المحدد غير صالح.',
        'role.exists' => 'الدور المحدد غير موجود.',
        'image.required' => 'الصورة مطلوبة.',

        // branches
        'branches.required' => 'يجب تحديد فرع واحد على الأقل لمشرفي الفروع.',
        'branches.array' => 'الفروع يجب أن تكون قائمة.',
        'branches.min' => 'يجب تحديد فرع واحد على الأقل.',
        'branches.*.integer' => 'معرّف الفرع يجب أن يكون رقمًا صحيحًا.',
        'branches.*.exists' => 'أحد الفروع المحددة غير موجود.',

        // branch_id (for select branch)
        'branch_id.required' => 'معرّف الفرع مطلوب.',
        'branch_id.integer' => 'معرّف الفرع يجب أن يكون رقمًا صحيحًا.',
        'branch_id.exists' => 'الفرع المحدد غير موجود.',
        'branch_id.in' => 'الفرع المحدد غير مرتبط بحسابك.',

        // phones (array)
        'phones.array' => 'قائمة أرقام الهاتف غير صالحة.',
        'phones.required' => 'يجب إدخال أرقام الهاتف.',
        'phones.*.number.required' => 'رقم الهاتف مطلوب عند إدخال قائمة الهواتف.',
        'phones.*.number.string' => 'رقم الهاتف يجب أن يكون نصًا.',
        'phones.*.number.max' => 'رقم الهاتف يجب ألا يزيد عن :max حرفًا.',
        'phones.*.country_code.string' => 'كود الدولة يجب أن يكون نصًا.',
        'phones.*.country_code.max' => 'كود الدولة يجب ألا يزيد عن :max أحرف.',
        'phones.*.type.in' => 'نوع الهاتف المحدد غير صالح.',
        'phones.*.is_primary.boolean' => 'الهاتف الأساسي يجب أن يكون قيمة منطقية.',

        // single phone (لو بتستخدم phone بدل phones)
        'phone.array' => 'بيانات الهاتف غير صالحة.',
        'phone.number.required' => 'رقم الهاتف مطلوب.',
        'phone.number.string' => 'رقم الهاتف يجب أن يكون نصًا.',
        'phone.number.max' => 'رقم الهاتف يجب ألا يزيد عن :max حرفًا.',
        'phone.country_code.string' => 'كود الدولة يجب أن يكون نصًا.',
        'phone.country_code.max' => 'كود الدولة يجب ألا يزيد عن :max أحرف.',
        'phone.type.in' => 'نوع الهاتف المحدد غير صالح.',
        'phone.is_primary.boolean' => 'الهاتف الأساسي يجب أن يكون قيمة منطقية.',
    ],
];
