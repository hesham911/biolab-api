<?php
use App\Models\Branch;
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
        'branches'  => Branch::class,
    ],


    'types' => ['mobile','landline','whatsapp','fax','other'],

    'default_country' => 'EG',


];