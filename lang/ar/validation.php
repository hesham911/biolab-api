<?php

return [

    /*
    |--------------------------------------------------------------------------
    | رسائل التحقق
    |--------------------------------------------------------------------------
    |
    | السطور التالية تحتوي على رسائل الأخطاء الافتراضية التي يستخدمها
    | الـ Validator. بعض القواعد لها عدة إصدارات مثل قواعد الحجم.
    | يمكنك تعديل كل رسالة لتناسب متطلبات تطبيقك.
    |
    */

    'accepted'             => 'حقل :attribute يجب أن يتم قبوله.',
    'accepted_if'          => 'حقل :attribute يجب أن يتم قبوله عندما يكون :other يساوي :value.',
    'active_url'           => 'حقل :attribute يجب أن يكون رابط URL صالح.',
    'after'                => 'حقل :attribute يجب أن يكون تاريخاً بعد :date.',
    'after_or_equal'       => 'حقل :attribute يجب أن يكون تاريخاً بعد أو يساوي :date.',
    'alpha'                => 'حقل :attribute يجب أن يحتوي على أحرف فقط.',
    'alpha_dash'           => 'حقل :attribute يجب أن يحتوي فقط على أحرف، أرقام، شرطات وشرطات سفلية.',
    'alpha_num'            => 'حقل :attribute يجب أن يحتوي فقط على أحرف وأرقام.',
    'any_of'               => 'قيمة الحقل :attribute غير صالحة.',
    'array'                => 'حقل :attribute يجب أن يكون مصفوفة.',
    'ascii'                => 'حقل :attribute يجب أن يحتوي على رموز وأحرف أبجدية رقمية أحادية البايت فقط.',
    'before'               => 'حقل :attribute يجب أن يكون تاريخاً قبل :date.',
    'before_or_equal'      => 'حقل :attribute يجب أن يكون تاريخاً قبل أو يساوي :date.',
    'between' => [
        'array'   => 'حقل :attribute يجب أن يحتوي بين :min و :max عنصر.',
        'file'    => 'حقل :attribute يجب أن يكون بين :min و :max كيلوبايت.',
        'numeric' => 'حقل :attribute يجب أن يكون بين :min و :max.',
        'string'  => 'حقل :attribute يجب أن يكون بين :min و :max حرفاً.',
    ],
    'boolean'              => 'حقل :attribute يجب أن يكون true أو false.',
    'can'                  => 'حقل :attribute يحتوي على قيمة غير مصرح بها.',
    'confirmed'            => 'تأكيد حقل :attribute غير متطابق.',
    'contains'             => 'حقل :attribute مفقود فيه قيمة مطلوبة.',
    'current_password'     => 'كلمة المرور غير صحيحة.',
    'date'                 => 'حقل :attribute يجب أن يكون تاريخاً صحيحاً.',
    'date_equals'          => 'حقل :attribute يجب أن يكون تاريخاً مساوياً لـ :date.',
    'date_format'          => 'حقل :attribute لا يطابق الصيغة :format.',
    'decimal'              => 'حقل :attribute يجب أن يحتوي على :decimal منازل عشرية.',
    'declined'             => 'حقل :attribute يجب رفضه.',
    'declined_if'          => 'حقل :attribute يجب رفضه عندما يكون :other يساوي :value.',
    'different'            => 'حقل :attribute و :other يجب أن يكونا مختلفين.',
    'digits'               => 'حقل :attribute يجب أن يكون :digits أرقام.',
    'digits_between'       => 'حقل :attribute يجب أن يكون بين :min و :max أرقام.',
    'dimensions'           => 'أبعاد الصورة في الحقل :attribute غير صالحة.',
    'distinct'             => 'حقل :attribute يحتوي على قيمة مكررة.',
    'doesnt_contain'       => 'حقل :attribute يجب ألا يحتوي على أي من القيم التالية: :values.',
    'doesnt_end_with'      => 'حقل :attribute يجب ألا ينتهي بأحد القيم التالية: :values.',
    'doesnt_start_with'    => 'حقل :attribute يجب ألا يبدأ بأحد القيم التالية: :values.',
    'email'                => 'حقل :attribute يجب أن يكون بريداً إلكترونياً صالحاً.',
    'ends_with'            => 'حقل :attribute يجب أن ينتهي بأحد القيم التالية: :values.',
    'enum'                 => 'القيمة المختارة في :attribute غير صالحة.',
    'exists'               => 'القيمة المختارة في :attribute غير صالحة.',
    'extensions'           => 'حقل :attribute يجب أن يكون بامتداد من: :values.',
    'file'                 => 'حقل :attribute يجب أن يكون ملفاً.',
    'filled'               => 'حقل :attribute يجب أن يحتوي على قيمة.',
    'gt' => [
        'array'   => 'حقل :attribute يجب أن يحتوي على أكثر من :value عنصر.',
        'file'    => 'حقل :attribute يجب أن يكون أكبر من :value كيلوبايت.',
        'numeric' => 'حقل :attribute يجب أن يكون أكبر من :value.',
        'string'  => 'حقل :attribute يجب أن يكون أكبر من :value حرفاً.',
    ],
    'gte' => [
        'array'   => 'حقل :attribute يجب أن يحتوي على :value عنصر أو أكثر.',
        'file'    => 'حقل :attribute يجب أن يكون أكبر من أو يساوي :value كيلوبايت.',
        'numeric' => 'حقل :attribute يجب أن يكون أكبر من أو يساوي :value.',
        'string'  => 'حقل :attribute يجب أن يكون أكبر من أو يساوي :value حرفاً.',
    ],
    'hex_color'            => 'حقل :attribute يجب أن يكون لوناً سداسياً صالحاً.',
    'image'                => 'حقل :attribute يجب أن يكون صورة.',
    'in'                   => 'القيمة المختارة في :attribute غير صالحة.',
    'in_array'             => 'حقل :attribute يجب أن يوجد في :other.',
    'in_array_keys'        => 'حقل :attribute يجب أن يحتوي على أحد المفاتيح التالية: :values.',
    'integer'              => 'حقل :attribute يجب أن يكون عدداً صحيحاً.',
    'ip'                   => 'حقل :attribute يجب أن يكون عنوان IP صالحاً.',
    'ipv4'                 => 'حقل :attribute يجب أن يكون عنوان IPv4 صالحاً.',
    'ipv6'                 => 'حقل :attribute يجب أن يكون عنوان IPv6 صالحاً.',
    'json'                 => 'حقل :attribute يجب أن يكون نص JSON صالح.',
    'list'                 => 'حقل :attribute يجب أن يكون قائمة.',
    'lowercase'            => 'حقل :attribute يجب أن يكون بأحرف صغيرة.',
    'lt' => [
        'array'   => 'حقل :attribute يجب أن يحتوي على أقل من :value عنصر.',
        'file'    => 'حقل :attribute يجب أن يكون أقل من :value كيلوبايت.',
        'numeric' => 'حقل :attribute يجب أن يكون أقل من :value.',
        'string'  => 'حقل :attribute يجب أن يكون أقل من :value حرفاً.',
    ],
    'lte' => [
        'array'   => 'حقل :attribute يجب ألا يحتوي على أكثر من :value عنصر.',
        'file'    => 'حقل :attribute يجب أن يكون أقل من أو يساوي :value كيلوبايت.',
        'numeric' => 'حقل :attribute يجب أن يكون أقل من أو يساوي :value.',
        'string'  => 'حقل :attribute يجب أن يكون أقل من أو يساوي :value حرفاً.',
    ],
    'mac_address'          => 'حقل :attribute يجب أن يكون عنوان MAC صالح.',
    'max' => [
        'array'   => 'حقل :attribute يجب ألا يحتوي على أكثر من :max عنصر.',
        'file'    => 'حقل :attribute يجب ألا يكون أكبر من :max كيلوبايت.',
        'numeric' => 'حقل :attribute يجب ألا يكون أكبر من :max.',
        'string'  => 'حقل :attribute يجب ألا يكون أكبر من :max حرفاً.',
    ],
    'max_digits'           => 'حقل :attribute يجب ألا يحتوي على أكثر من :max أرقام.',
    'mimes'                => 'حقل :attribute يجب أن يكون ملفاً من النوع: :values.',
    'mimetypes'            => 'حقل :attribute يجب أن يكون ملفاً من النوع: :values.',
    'min' => [
        'array'   => 'حقل :attribute يجب أن يحتوي على الأقل :min عنصر.',
        'file'    => 'حقل :attribute يجب أن يكون على الأقل :min كيلوبايت.',
        'numeric' => 'حقل :attribute يجب أن يكون على الأقل :min.',
        'string'  => 'حقل :attribute يجب أن يكون على الأقل :min حرفاً.',
    ],
    'min_digits'           => 'حقل :attribute يجب أن يحتوي على الأقل :min أرقام.',
    'missing'              => 'حقل :attribute يجب أن يكون مفقوداً.',
    'missing_if'           => 'حقل :attribute يجب أن يكون مفقوداً عندما يكون :other يساوي :value.',
    'missing_unless'       => 'حقل :attribute يجب أن يكون مفقوداً إلا إذا كان :other في :values.',
    'missing_with'         => 'حقل :attribute يجب أن يكون مفقوداً عند وجود :values.',
    'missing_with_all'     => 'حقل :attribute يجب أن يكون مفقوداً عند وجود :values جميعاً.',
    'multiple_of'          => 'حقل :attribute يجب أن يكون من مضاعفات :value.',
    'not_in'               => 'القيمة المختارة في :attribute غير صالحة.',
    'not_regex'            => 'صيغة حقل :attribute غير صالحة.',
    'numeric'              => 'حقل :attribute يجب أن يكون رقماً.',
    'password' => [
        'letters'       => 'حقل :attribute يجب أن يحتوي على حرف واحد على الأقل.',
        'mixed'         => 'حقل :attribute يجب أن يحتوي على حرف كبير وحرف صغير على الأقل.',
        'numbers'       => 'حقل :attribute يجب أن يحتوي على رقم واحد على الأقل.',
        'symbols'       => 'حقل :attribute يجب أن يحتوي على رمز واحد على الأقل.',
        'uncompromised' => 'القيمة المدخلة في :attribute ظهرت في تسريب بيانات. يرجى اختيار قيمة أخرى.',
    ],
    'present'              => 'حقل :attribute يجب أن يكون موجوداً.',
    'present_if'           => 'حقل :attribute يجب أن يكون موجوداً عندما يكون :other يساوي :value.',
    'present_unless'       => 'حقل :attribute يجب أن يكون موجوداً إلا إذا كان :other يساوي :value.',
    'present_with'         => 'حقل :attribute يجب أن يكون موجوداً عند وجود :values.',
    'present_with_all'     => 'حقل :attribute يجب أن يكون موجوداً عند وجود :values جميعاً.',
    'prohibited'           => 'حقل :attribute ممنوع.',
    'prohibited_if'        => 'حقل :attribute ممنوع عندما يكون :other يساوي :value.',
    'prohibited_if_accepted' => 'حقل :attribute ممنوع عندما يكون :other مقبول.',
    'prohibited_if_declined' => 'حقل :attribute ممنوع عندما يكون :other مرفوض.',
    'prohibited_unless'    => 'حقل :attribute ممنوع إلا إذا كان :other في :values.',
    'prohibits'            => 'حقل :attribute يمنع :other من الوجود.',
    'regex'                => 'صيغة حقل :attribute غير صالحة.',
    'required'             => 'حقل :attribute مطلوب.',
    'required_array_keys'  => 'حقل :attribute يجب أن يحتوي على مفاتيح: :values.',
    'required_if'          => 'حقل :attribute مطلوب عندما يكون :other يساوي :value.',
    'required_if_accepted' => 'حقل :attribute مطلوب عندما يكون :other مقبول.',
    'required_if_declined' => 'حقل :attribute مطلوب عندما يكون :other مرفوض.',
    'required_unless'      => 'حقل :attribute مطلوب إلا إذا كان :other في :values.',
    'required_with'        => 'حقل :attribute مطلوب عند وجود :values.',
    'required_with_all'    => 'حقل :attribute مطلوب عند وجود :values جميعاً.',
    'required_without'     => 'حقل :attribute مطلوب عند غياب :values.',
    'required_without_all' => 'حقل :attribute مطلوب عند غياب كل :values.',
    'same'                 => 'حقل :attribute يجب أن يطابق :other.',
    'size' => [
        'array'   => 'حقل :attribute يجب أن يحتوي على :size عنصر.',
        'file'    => 'حقل :attribute يجب أن يكون :size كيلوبايت.',
        'numeric' => 'حقل :attribute يجب أن يكون :size.',
        'string'  => 'حقل :attribute يجب أن يكون :size حرفاً.',
    ],
    'starts_with'          => 'حقل :attribute يجب أن يبدأ بأحد القيم التالية: :values.',
    'string'               => 'حقل :attribute يجب أن يكون نصاً.',
    'timezone'             => 'حقل :attribute يجب أن يكون منطقة زمنية صالحة.',
    'unique'               => 'قيمة :attribute مستخدمة من قبل.',
    'uploaded'             => 'فشل في رفع حقل :attribute.',
    'uppercase'            => 'حقل :attribute يجب أن يكون بأحرف كبيرة.',
    'url'                  => 'حقل :attribute يجب أن يكون رابط URL صالح.',
    'ulid'                 => 'حقل :attribute يجب أن يكون ULID صالح.',
    'uuid'                 => 'حقل :attribute يجب أن يكون UUID صالح.',

    /*
    |--------------------------------------------------------------------------
    | رسائل تحقق مخصصة
    |--------------------------------------------------------------------------
    |
    | هنا يمكنك تحديد رسائل تحقق مخصصة لسمات معينة باستخدام
    | "attribute.rule" لتسمية السطور.
    |
    */

    'custom' => [
        'attribute-name' => [
            'rule-name' => 'رسالة مخصصة',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | أسماء الحقول
    |--------------------------------------------------------------------------
    |
    | السطور التالية تُستخدم لاستبدال :attribute بأسماء أوضح مثل
    | "البريد الإلكتروني" بدلاً من "email".
    |
    */

    'attributes' => [],

];
