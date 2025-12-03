<?php

return [
    'attributes' => [
        'name_ar' => 'Arabic Name',
        'name_en' => 'English Name',
        'image' => 'Logo',
        'is_active' => 'Status',
    ],

    'responses' => [
        'create' => 'Manufacturer created successfully.',
        'update' => 'Manufacturer updated successfully.',
        'delete' => 'Manufacturer deleted successfully.',
        'index' => 'Manufacturers list retrieved successfully.',
        'show' => 'Manufacturer details retrieved successfully.',
    ],

    'validation' => [
        'name_ar.required' => 'The Arabic name is required.',
        'name_ar.string' => 'The Arabic name must be a string.',
        'name_ar.max' => 'The Arabic name must not exceed :max characters.',

        'name_en.required' => 'The English name is required.',
        'name_en.string' => 'The English name must be a string.',
        'name_en.max' => 'The English name must not exceed :max characters.',

        'image.required' => 'Logo is required.',
        'is_active.boolean' => 'The status value must be true or false.',
    ],
];

