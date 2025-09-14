<?php
return [
    'attributes' => [
        'name_en'         => 'English Name',
        'name_ar'         => 'Arabic Name',
        'address_ar'      => 'Arabic Address',
        'address_en'      => 'English Address',
        'organization_id' => 'Organization',
        'latitude'        => 'Latitude',
        'longitude'       => 'Longitude',
        'country_id'      => 'Country',
        'state_id'        => 'State',
        'city_id'         => 'City',
        'is_active'       => 'Active',
    ],

    'responses' => [
        'create' => 'Organization branch created successfully.',
        'update' => 'Organization branch updated successfully.',
        'delete' => 'Organization branch deleted successfully.',
        'index'  => 'Organization branches list retrieved successfully.',
        'show'   => 'Organization branch details retrieved successfully.',
    ],

    'validation' => [
        'name_en.required' => 'The English name is required.',
        'name_en.string'   => 'The English name must be a string.',
        'name_en.regex'    => 'The English name may only contain letters and spaces.',
        'name_en.max'      => 'The English name must not exceed :max characters.',

        'name_ar.required' => 'The Arabic name is required.',
        'name_ar.string'   => 'The Arabic name must be a string.',
        'name_ar.max'      => 'The Arabic name must not exceed :max characters.',

        'address_ar.required' => 'The Arabic address is required.',
        'address_ar.string'   => 'The Arabic address must be a string.',
        'address_en.required' => 'The English address is required.',
        'address_en.string'   => 'The English address must be a string.',

        'organization_id.required' => 'The organization is required.',
        'organization_id.integer'  => 'The organization must be a valid ID.',
        'organization_id.exists'   => 'The selected organization does not exist.',

        'latitude.numeric'   => 'Latitude must be a valid number.',
        'latitude.between'   => 'Latitude must be between -90 and 90.',
        'longitude.numeric'  => 'Longitude must be a valid number.',
        'longitude.between'  => 'Longitude must be between -180 and 180.',
        'longitude.required_with' => 'Longitude is required when latitude is provided.',
        'latitude.required_with'  => 'Latitude is required when longitude is provided.',

        'country_id.exists'  => 'The selected country does not exist.',
        'state_id.exists'    => 'The selected state does not exist.',
        'city_id.exists'     => 'The selected city does not exist.',

        'is_active.boolean' => 'Active must be true or false.',
    ],
];


