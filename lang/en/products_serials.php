<?php

return [
    'attributes' => [
        'product_id'        => 'product',
        'serial_number'     => 'serial number',
        'warranty_start_at' => 'warranty start date',
        'warranty_end_at'   => 'warranty end date',
    ],

    // Used by FormRequest::messages()
    'validation' => [
        'product_id.required' => 'The :attribute is required.',
        'product_id.integer'  => 'The :attribute must be an integer.',
        'product_id.exists'   => 'The selected :attribute is invalid.',

        'serial_number.required' => 'The :attribute is required.',
        'serial_number.string'   => 'The :attribute must be a string.',
        'serial_number.max'      => 'The :attribute may not be greater than :max characters.',
        'serial_number.unique'   => 'This :attribute has already been taken.',

        'warranty_start_at.required'   => 'The :attribute is required.',
        'warranty_start_at.date'       => 'The :attribute must be a valid date.',
        'warranty_start_at.date_format'=> 'The :attribute does not match the format :format.',

        'warranty_end_at.required'     => 'The :attribute is required.',
        'warranty_end_at.date'         => 'The :attribute must be a valid date.',
        'warranty_end_at.date_format'  => 'The :attribute does not match the format :format.',
        'warranty_end_at.after_or_equal' => 'The :attribute must be a date after or equal to :date.',
    ],

    // Controller/service responses you referenced earlier
    'responses' => [
        'index'   => 'Product serials list retrieved successfully.',
        'show'    => 'Product serial retrieved successfully.',
        'create'  => 'Product serial created successfully.',
        'update'  => 'Product serial updated successfully.',
        'delete'  => 'Product serial deleted successfully.',
        'blocked'   => 'Product serial has been blocked.',
        'unblocked' => 'Product serial has been unblocked.',
        'unavailable' => 'this product is not available',
    ],

    'status' => [
        'available'     => 'Available',
        'reserved'      => 'Reserved',
        'allocated'     => 'Allocated',
        'shipped'       => 'Shipped',
        'delivered'     => 'Delivered',
        'working'       => 'Working',
        'maintenance'   => 'Maintenance',
        'scrapped'      => 'Scrapped',
    ],
];
