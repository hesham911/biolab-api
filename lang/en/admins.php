<?php

return [
    'attributes' => [
        'name'   => 'name',
        'roles'  => 'roles',
        'image'  => 'image',
    ],

    'responses' => [
        'create' => 'Admin user created successfully.',
        'update' => 'Admin user updated successfully.',
        'delete' => 'Admin user deleted successfully.',
        'index'  => 'Admin users list fetched successfully.',
        'show'   => 'Admin user details fetched successfully.',
    ],

    'validation' => [
        'name.required'     => 'The name field is required.',
        'name.string'       => 'The name must be a string.',
        'name.max'          => 'The name may not be greater than :max characters.',
        'email.required'    => 'Email is required',
        'email.email'       => 'The email is not valid',
        'email.unique'      => 'This email is add before',
        'role.exists'       => 'The selected role is invalid.',
        'image.required'    => 'The image field is required.',
    ],
];
