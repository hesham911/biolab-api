<?php
return [
    'attributes' => [
        'name_en'   => 'English Name',
        'name_er'   => 'Arabic Name',
        'latitude'  => 'Latitude',
        'longitude' => 'Longitude',
        'country_id'=> 'Country',
        'state_id'  => 'State',
        'city_id'   => 'City',
    ],

    'responses' => [
        'create' => 'Branch created successfully.',
        'update' => 'Branch updated successfully.',
        'delete' => 'Branch deleted successfully.',
        'index'  => 'Branches list retrieved successfully.',
        'show'   => 'Branch details retrieved successfully.',
    ],

    'validation' => [
        'name_en.required'   => 'The English name is required.',
        'name_en.string'     => 'The English name must be a string.',
        'name_en.regex'      => 'The English name may only contain letters and spaces.',
        'name_en.max'        => 'The English name must not exceed :max characters.',

        'name_er.required'   => 'The Arabic name is required.',
        'name_er.string'     => 'The Arabic name must be a string.',
        'name_er.max'        => 'The Arabic name must not exceed :max characters.',

        'latitude.numeric'   => 'Latitude must be a valid number.',
        'latitude.between'   => 'Latitude must be between -90 and 90.',
        'longitude.numeric'  => 'Longitude must be a valid number.',
        'longitude.between'  => 'Longitude must be between -180 and 180.',
        'longitude.required_with' => 'Longitude is required when latitude is provided.',
        'latitude.required_with'  => 'Latitude is required when longitude is provided.',

        'country_id.exists'  => 'The selected country does not exist.',
        'state_id.exists'    => 'The selected state does not exist.',
        'city_id.exists'     => 'The selected city does not exist.',
    ],
];
