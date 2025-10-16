<?php

return [
    'attributes' => [
        'number'                 => 'phone number',
        'country_code'           => 'country code',
        'type'                   => 'phone type',
        'is_primary'             => 'primary phone',

        // When sending an array of phones
        'phones'                 => 'phones',
        'phones.*.number'        => 'phone number',
        'phones.*.country_code'  => 'country code',
        'phones.*.type'          => 'phone type',
        'phones.*.is_primary'    => 'primary phone',
    ],

    'responses' => [
        'create'       => 'Phone number created successfully.',
        'update'       => 'Phone number updated successfully.',
        'delete'       => 'Phone number deleted successfully.',
        'index'        => 'Phone numbers fetched successfully.',
        'show'         => 'Phone number fetched successfully.',
        'primary_set'  => 'Phone number set as primary successfully.',
    ],

    'validation' => [
        // Single keys
        'number.required'        => 'The phone number field is required.',
        'number.string'          => 'The phone number must be a string.',
        'number.max'             => 'The phone number may not be greater than :max characters.',

        'country_code.string'    => 'The country code must be a string.',
        'country_code.max'       => 'The country code may not be greater than :max characters.',
        'country_code.in'        => 'The country code is invalid. Allowed values: :values.',

        'type.in'                => 'The phone type is invalid. Allowed values: :values.',
        'is_primary.boolean'     => 'The primary phone field must be true or false.',

        // When using phones as an array
        'phones.required'        => 'The phones field is required.',
        'phones.array'           => 'The phones field must be an array.',
        'phones.min'             => 'At least one phone number is required.',
        'phones.size'            => 'Exactly one phone number must be provided for this entity.',

        'phones.*.number.required'       => 'The phone number field is required.',
        'phones.*.number.string'         => 'The phone number must be a string.',
        'phones.*.number.max'            => 'The phone number may not be greater than :max characters.',

        'phones.*.country_code.string'   => 'The country code must be a string.',
        'phones.*.country_code.max'      => 'The country code may not be greater than :max characters.',
        'phones.*.country_code.in'       => 'The country code is invalid. Allowed values: :values.',

        'phones.*.type.in'               => 'The phone type is invalid. Allowed values: :values.',
        'phones.*.is_primary.boolean'    => 'The primary phone field must be true or false.',
        'number_invalid'                 => 'Number is not correct'
    ],
];
