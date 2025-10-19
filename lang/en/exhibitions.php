<?php

return [
    'attributes' => [
        // Customer
        'name'       => 'Name',
        'email'      => 'Email',
        'password'   => 'Password',
        'is_active'  => 'Status',

        // Phones (array or single)
        'phones'                   => 'Phones',
        'phones.*.id'              => 'Phone ID',
        'phones.*.number'          => 'Phone number',
        'phones.*.country_code'    => 'Country code',
        'phones.*.type'            => 'Phone type',
        'phones.*.is_primary'      => 'Primary phone',

        'phone'                    => 'Phone',
        'phone.id'                 => 'Phone ID',
        'phone.number'             => 'Phone number',
        'phone.country_code'       => 'Country code',
        'phone.type'               => 'Phone type',
        'phone.is_primary'         => 'Primary phone',
    ],

    'responses' => [
        'create'             => 'exhibition created successfully.',
        'update'             => 'exhibition updated successfully.',
        'delete'             => 'exhibition deleted successfully.',
        'index'              => 'exhibition fetched successfully.',
        'show'               => 'exhibition fetched successfully.',
        'un-send-password'   => 'Fail sent password to exhibition',
        'send-password'      => 'success sent password to exhibition',
    ],

    'mail'       => [
        'subject'       => 'Your customer account details'
    ],

    'validation' => [
        // name
        'name.required' => 'The name field is required.',
        'name.string'   => 'The name must be a string.',
        'name.max'      => 'The name may not be greater than :max characters.',

        // email
        'email.required' => 'The email field is required.',
        'email.email'    => 'The email format is invalid.',
        'email.max'      => 'The email may not be greater than :max characters.',
        'email.unique'   => 'The email has already been taken.',

        // password
        'password.required' => 'The password field is required.',
        'password.string'   => 'The password must be a string.',
        'password.min'      => 'The password must be at least :min characters.',

        // is_active
        'is_active.boolean' => 'The status must be true or false.',

        // phones (array)
        'phones.array'                 => 'The phones field must be an array.',
        'phones.required'              => 'At least one phone is required.',
        'phones.*.number.required'     => 'The phone number is required when phones are present.',
        'phones.*.number.string'       => 'The phone number must be a string.',
        'phones.*.number.max'          => 'The phone number may not be greater than :max characters.',
        'phones.*.country_code.string' => 'The country code must be a string.',
        'phones.*.country_code.max'    => 'The country code may not be greater than :max characters.',
        'phones.*.type.in'             => 'The selected phone type is invalid.',
        'phones.*.is_primary.boolean'  => 'The primary phone must be a boolean value.',

        // single phone
        'phone.array'                  => 'The phone field must be an array.',
        'phone.number.required'        => 'The phone number is required.',
        'phone.number.string'          => 'The phone number must be a string.',
        'phone.number.max'             => 'The phone number may not be greater than :max characters.',
        'phone.country_code.string'    => 'The country code must be a string.',
        'phone.country_code.max'       => 'The country code may not be greater than :max characters.',
        'phone.type.in'                => 'The selected phone type is invalid.',
        'phone.is_primary.boolean'     => 'The primary phone must be a boolean value.',
    ],
];
