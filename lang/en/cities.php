<?php

return [
    'attributes' => [
        'name' => 'City Name',
        'country_id' => 'Country',
        'state_id' => 'State',
    ],

    'responses' => [
        'create' => 'City created successfully.',
        'update' => 'City updated successfully.',
        'index' => 'Cities list retrieved successfully.',
        'show' => 'City details retrieved successfully.',
    ],

    'validation' => [
        'name.required' => 'The city name is required.',
        'name.string' => 'The city name must be a string.',
        'name.max' => 'The city name must not exceed :max characters.',
        'name.unique' => 'This city already exists in the selected state.',

        'country_id.required' => 'The country is required.',
        'country_id.integer' => 'The country is invalid.',
        'country_id.exists' => 'The selected country does not exist.',

        'state_id.required' => 'The state is required.',
        'state_id.integer' => 'The state is invalid.',
        'state_id.exists' => 'The selected state does not belong to the selected country.',
    ],
];
