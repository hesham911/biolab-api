<?php

return [
    'attributes' => [
        'name' => 'name',
        'email' => 'email',
        'username' => 'username',
        'type' => 'admin type',
        'roles' => 'roles',
        'image' => 'image',
        'branches' => 'branches',
        'branches.*' => 'branch',
        'branch_id' => 'branch',

        // Phones (array or single)
        'phones' => 'Phones',
        'phones.*.id' => 'Phone ID',
        'phones.*.number' => 'Phone number',
        'phones.*.country_code' => 'Country code',
        'phones.*.type' => 'Phone type',
        'phones.*.is_primary' => 'Primary phone',

        'phone' => 'Phone',
        'phone.id' => 'Phone ID',
        'phone.number' => 'Phone number',
        'phone.country_code' => 'Country code',
        'phone.type' => 'Phone type',
        'phone.is_primary' => 'Primary phone',
    ],

    'responses' => [
        'create' => 'Admin user created successfully.',
        'update' => 'Admin user updated successfully.',
        'delete' => 'Admin user deleted successfully.',
        'index' => 'Admin users list fetched successfully.',
        'show' => 'Admin user details fetched successfully.',
        'un-send-password' => 'Fail sent password to Admin',
        'send-password' => 'success sent password to Admin',
        'branch_selected' => 'Current branch selected successfully.',
        'not_branch_admin' => 'This operation is only available for branch admins.',
    ],

    'mail' => [
        'subject' => 'Your Admin account details',
    ],
    'validation' => [
        'name.required' => 'The name field is required.',
        'name.string' => 'The name must be a string.',
        'name.max' => 'The name may not be greater than :max characters.',
        'email.required' => 'Email is required',
        'email.email' => 'The email is not valid',
        'email.unique' => 'This email is add before',
        'username.required' => 'The username field is required.',
        'username.string' => 'The username must be a string.',
        'username.unique' => 'This username has been taken.',
        'type.required' => 'The admin type is required.',
        'type.string' => 'The type must be a string.',
        'type.in' => 'The selected admin type is invalid.',
        'role.exists' => 'The selected role is invalid.',
        'image.required' => 'The image field is required.',

        // branches
        'branches.required' => 'At least one branch is required for branch admins.',
        'branches.array' => 'The branches must be an array.',
        'branches.min' => 'At least one branch is required.',
        'branches.*.integer' => 'The branch ID must be an integer.',
        'branches.*.exists' => 'One of the selected branches does not exist.',

        // branch_id (for select branch)
        'branch_id.required' => 'The branch ID is required.',
        'branch_id.integer' => 'The branch ID must be an integer.',
        'branch_id.exists' => 'The selected branch does not exist.',
        'branch_id.in' => 'The selected branch is not associated with your account.',

        // phones (array)
        'phones.array' => 'The phones field must be an array.',
        'phones.required' => 'At least one phone is required.',
        'phones.*.number.required' => 'The phone number is required when phones are present.',
        'phones.*.number.string' => 'The phone number must be a string.',
        'phones.*.number.max' => 'The phone number may not be greater than :max characters.',
        'phones.*.country_code.string' => 'The country code must be a string.',
        'phones.*.country_code.max' => 'The country code may not be greater than :max characters.',
        'phones.*.type.in' => 'The selected phone type is invalid.',
        'phones.*.is_primary.boolean' => 'The primary phone must be a boolean value.',

        // single phone
        'phone.array' => 'The phone field must be an array.',
        'phone.number.required' => 'The phone number is required.',
        'phone.number.string' => 'The phone number must be a string.',
        'phone.number.max' => 'The phone number may not be greater than :max characters.',
        'phone.country_code.string' => 'The country code must be a string.',
        'phone.country_code.max' => 'The country code may not be greater than :max characters.',
        'phone.type.in' => 'The selected phone type is invalid.',
        'phone.is_primary.boolean' => 'The primary phone must be a boolean value.',
    ],
];
