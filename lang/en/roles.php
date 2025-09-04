<?php
return [
    'attributes' => [
        'slug_en'     => 'English Identifier',
        'slug_ar'     => 'Arabic Identifier',
        'permissions' => 'Permissions',
    ],

    'responses' => [
        'create' => 'Job created successfully.',
        'update' => 'Job updated successfully.',
        'delete' => 'Job deleted successfully.',
        'index'  => 'Jobs list retrieved successfully.',
        'show'   => 'Job details retrieved successfully.',
    ],

    'validation' => [
        'slug_en.required' => 'The English identifier is required.',
        'slug_en.string'   => 'The English identifier must be a string.',
        'slug_en.regex'    => 'The English identifier may only contain letters and spaces.',
        'slug_en.max'      => 'The English identifier must not exceed :max characters.',

        'slug_ar.required' => 'The Arabic identifier is required.',
        'slug_ar.string'   => 'The Arabic identifier must be a string.',
        'slug_ar.max'      => 'The Arabic identifier must not exceed :max characters.',

        'permissions.required' => 'The permissions list is required.',
        'permissions.array'    => 'The permissions list must be an array.',
        'permissions.*.exists' => 'One of the selected permissions does not exist.',
    ],
];
