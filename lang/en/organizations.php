<?php
return [
    'attributes' => [
        // Organization
        'name_en'   => 'English Name',
        'name_ar'   => 'Arabic Name',
        'type_id'   => 'Organization Type',
        'is_active' => 'Status',
        'website'   => 'Website',

        // Branches
        'branches'                   => 'Branches',
        'branches.*.id'              => 'Branch ID',
        'branches.*.delete'          => 'Delete Branch',
        'branches.*.name_en'         => 'Branch Name (EN)',
        'branches.*.name_ar'         => 'Branch Name (AR)',
        'branches.*.address_en'      => 'Branch Address (EN)',
        'branches.*.address_ar'      => 'Branch Address (AR)',
        'branches.*.latitude'        => 'Latitude',
        'branches.*.longitude'       => 'Longitude',
        'branches.*.city_id'         => 'City',
        'branches.*.state_id'        => 'State',
        'branches.*.country_id'      => 'Country',
        'branches.*.is_active'       => 'Branch Status',

        // Manager (Owner customer payload)
        'manager'                    => 'Manager',
        'manager.name'               => 'Manager Name',
        'manager.email'              => 'Manager Email',
        'manager.phones'             => 'Manager Phones',
        'manager.phones.*.id'        => 'Phone ID',
        'manager.phones.*.delete'    => 'Delete Phone',
        'manager.phones.*.number'    => 'Phone Number',
        'manager.phones.*.country_code' => 'Country Code',
        'manager.phones.*.type'      => 'Phone Type',
        'manager.phones.*.is_primary'=> 'Primary Phone',
    ],

    'responses' => [
        'create' => 'Organization created successfully.',
        'update' => 'Organization updated successfully.',
        'delete' => 'Organization deleted successfully.',
        'index'  => 'Organizations list retrieved successfully.',
        'show'   => 'Organization details retrieved successfully.',
    ],

    'allTypes' => 'All Types',
    'allBranches' => 'All Branches',
    'biolabBranch' => 'Biolab Branch',

    'validation' => [
        // Organization fields
        'name_en.required' => 'English name is required.',
        'name_en.string'   => 'English name must be a string.',
        'name_en.regex'    => 'English name may contain letters and spaces only.',
        'name_en.max'      => 'English name may not be greater than :max characters.',

        'name_ar.required' => 'Arabic name is required.',
        'name_ar.string'   => 'Arabic name must be a string.',
        'name_ar.max'      => 'Arabic name may not be greater than :max characters.',

        'type_id.required' => 'Organization type is required.',
        'type_id.integer'  => 'Organization type must be a valid identifier.',
        'type_id.exists'   => 'The selected organization type is invalid.',

        'is_active.boolean' => 'Status must be true or false.',
        'website.url'       => 'The website URL is invalid.',

        // Branches array (guided messages)
        'branches.required' => 'At least one branch is required.',
        'branches.array'    => 'Branches payload must be an array.',
        'branches.min'      => 'At least one branch is required.',
        'branch_not_found'  => 'The specified branch was not found.',
        'branch_create_fields_required' => 'Branch English/Arabic names and city are required when creating a branch.',

        // Per-branch
        'city_required'            => 'City is required.',
        'city_not_found'           => 'The specified city was not found.',
        'lat_lng_pair_required'    => 'Latitude and longitude must be provided together or both omitted.',

        'branch_name_en_required'  => 'Branch English name is required.',
        'branch_name_ar_required'  => 'Branch Arabic name is required.',

        // Manager (owner)
        'manager_name_required'    => 'Manager name is required when manager data is provided.',
        'manager_email_required'   => 'Manager email is required when manager data is provided.',
        'manager.email.unique' => 'The manager email has already been taken.',
        'manager_name_invalid'     => 'Manager name is invalid.',
    ],
];
