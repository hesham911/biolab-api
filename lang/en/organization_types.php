<?php
return [
    'attributes' => [
        'name_en'   => 'English Name',
        'name_ar'   => 'Arabic Name',
        'is_active' => 'Active',
    ],

    'responses' => [
        'create' => 'Organization type created successfully.',
        'update' => 'Organization type updated successfully.',
        'delete' => 'Organization type deleted successfully.',
        'index'  => 'Organization types list retrieved successfully.',
        'show'   => 'Organization type details retrieved successfully.',
    ],

    'validation' => [
        'name_en.required' => 'The English name is required.',
        'name_en.string'   => 'The English name must be a string.',
        'name_en.regex'    => 'The English name may only contain letters and spaces.',
        'name_en.max'      => 'The English name must not exceed :max characters.',

        'name_ar.required' => 'The Arabic name is required.',
        'name_ar.string'   => 'The Arabic name must be a string.',
        'name_ar.max'      => 'The Arabic name must not exceed :max characters.',

        'is_active.boolean' => 'Active must be true or false.',
    ],
];


