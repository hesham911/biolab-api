<?php

return [
    'source' => ['seller' => 'seller', 'dashboard' => 'dashboard'],
    'type' => [
        'biolab' => 'Biolab branch',
        'exhibition' => 'Exhibition',
    ],
    'status' => [
        'new' => 'New',
        'to_exhibition' => 'In exhibition',
        'to_store' => 'In Stock',
        'to_delivery' => 'Ready to Delivery',
        'out_for_delivery' => 'Out for Delivery',
        'delivered' => 'Delivered',
        'delivery_failed' => 'Delivery Failed',
        'on_hold' => 'On Hold',
        'cancelled' => 'Cancelled',
    ],
    'delivery_failure_reason' => [
        'customer_unavailable' => 'Customer unavailable',
        'customer_refused' => 'Customer refused the order',
        'wrong_address' => 'Wrong address',
        'unreachable' => 'Could not reach the customer',
        'other' => 'Other',
    ],
    'responses' => [
        'invalid_start_delivery' => 'This order cannot be started for delivery in its current status.',
        'invalid_complete_delivery' => 'This order can only be completed while it is out for delivery.',
        'invalid_fail_delivery' => 'This order can only be marked as not delivered while it is out for delivery.',
    ],
];
