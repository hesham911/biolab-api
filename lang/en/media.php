<?php

return [
    'strict_image' => [
        'not_file'         => 'The :attribute must be an uploaded image file.',
        'too_large'        => 'The :attribute may not be greater than :max_kb kilobytes.',
        'invalid_mime'     => 'The :attribute must be a valid image of type: :mimes.',
        'unreadable'       => 'The :attribute is not a readable image.',
        'too_wide_or_tall' => 'The :attribute dimensions may not exceed :max_width × :max_height pixels.',
    ],

    'attributes' => [
        'image'         => 'image',
        'avatar'        => 'avatar',
        'product_image' => 'product image',
        'branch_image'  => 'branch image',
    ],
];
