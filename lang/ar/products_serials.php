<?php

return [
    'attributes' => [
        'product_id'        => 'المنتج',
        'serial_number'     => 'رقم السيريال',
        'warranty_start_at' => 'تاريخ بداية الضمان',
        'warranty_end_at'   => 'تاريخ نهاية الضمان',
    ],

    'validation' => [
        'product_id.required' => 'حقل :attribute مطلوب.',
        'product_id.integer'  => 'حقل :attribute يجب أن يكون رقمًا صحيحًا.',
        'product_id.exists'   => 'القيمة المختارة في :attribute غير صحيحة.',

        'serial_number.required' => 'حقل :attribute مطلوب.',
        'serial_number.string'   => 'حقل :attribute يجب أن يكون نصًا.',
        'serial_number.max'      => 'حقل :attribute لا يجب أن يزيد عن :max حرفًا.',
        'serial_number.unique'   => 'قيمة :attribute مستخدمة من قبل.',

        'warranty_start_at.required'    => 'حقل :attribute مطلوب.',
        'warranty_start_at.date'        => 'حقل :attribute يجب أن يكون تاريخًا صحيحًا.',
        'warranty_start_at.date_format' => 'حقل :attribute لا يطابق الصيغة :format.',

        'warranty_end_at.required'      => 'حقل :attribute مطلوب.',
        'warranty_end_at.date'          => 'حقل :attribute يجب أن يكون تاريخًا صحيحًا.',
        'warranty_end_at.date_format'   => 'حقل :attribute لا يطابق الصيغة :format.',
        'warranty_end_at.after_or_equal'=> 'حقل :attribute يجب أن يكون تاريخًا مساويًا أو بعد :date.',
    ],

    'responses' => [
        'index'     => 'تم جلب قائمة أرقام السيريال بنجاح.',
        'show'      => 'تم جلب بيانات السيريال بنجاح.',
        'create'    => 'تم إنشاء رقم السيريال بنجاح.',
        'update'    => 'تم تحديث رقم السيريال بنجاح.',
        'delete'    => 'تم حذف رقم السيريال بنجاح.',
        'blocked'   => 'تم حظر رقم السيريال.',
        'unblocked' => 'تم إلغاء حظر رقم السيريال.',
        'unavailable' => 'تم بيع هذا المنتج',
    ],
    'status' => [
        'available'     => 'متوفر',
        'reserved'      => 'تم الحجز',
        'allocated'     => 'مخصص',
        'shipped'       => 'تم الشحن',
        'delivered'     => 'تم التوصيل',
        'working'       => 'يعمل',
        'maintenance'   => 'تحت الصيانه',
        'scrapped'      => 'تم الايقاف',
    ],
];
