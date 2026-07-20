<?php

return [
    'messages' => [
        'assign_success' => 'Assign the ticket for engineer successfully',
    ],
    'authorization' => [
        'engineer_not_assigned' => 'Only the assigned engineer can submit signatures for this ticket.',
        'customer_not_owner' => 'This ticket does not belong to your customer account.',
    ],
    'validation' => [
        'visit_ticket_mismatch' => 'The selected visit does not belong to this ticket.',
        'engineer_name_required_with' => 'Engineer name is required when an engineer signature is provided.',
        'engineer_signature_required_with' => 'Engineer signature is required when an engineer name is provided.',
        'customer_name_required_with' => 'Customer name is required when a customer signature is provided.',
        'customer_signature_required_with' => 'Customer signature is required when a customer name is provided.',
        'at_least_one_signature_pair' => 'Provide at least one complete signature pair (name and signature).',
    ],
    'report' => [
        'pending_signatures' => [
            'both' => 'Pending engineer and customer signatures',
            'engineer' => 'Pending engineer signature',
            'customer' => 'Pending customer signature',
        ],
        'pdf_regeneration_failed' => 'The signature was saved and the ticket status was updated. The PDF report could not be refreshed yet; it will be regenerated automatically the next time the report is opened. Do not resubmit the signature.',
    ],
];
