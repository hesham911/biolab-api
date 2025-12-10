<?php

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Engineer;

return [

    /*
    |--------------------------------------------------------------------------
    | Supported Phoneable Models
    |--------------------------------------------------------------------------
    |
    | هنا بتحدد كل الـ modules (الموديلات) اللي ممكن يكون ليها أرقام تليفون.
    | المفتاح (key) = الاسم اللي هيظهر في الراوت {type}
    | القيمة (value) = المسار الكامل للموديل.
    |
    */

    'owners' => [
        'branches' => Branch::class,
        'customers' => Customer::class,
        'engineers' => Engineer::class,
    ],

    'types' => ['mobile', 'landline', 'whatsapp', 'fax', 'other'],

    'default_country' => 'YE',

];
