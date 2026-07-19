<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Ticket Service Report Template
    |--------------------------------------------------------------------------
    |
    | Blade view used to render the maintenance Service Report PDF. Switch to
    | 'reports.ticket-report-quality' to use the official Quality Management
    | layout; switch back for instant rollback. Historical stored PDFs are
    | never touched — only future generations use the selected template.
    |
    */

    'ticket_template' => env('REPORTS_TICKET_TEMPLATE', 'reports.ticket-report'),

    /*
    |--------------------------------------------------------------------------
    | Per-Template Page Setup
    |--------------------------------------------------------------------------
    |
    | mPDF page configuration for each template. The quality template mirrors
    | the official Word form: Letter size with 0.5 inch (12.7 mm) margins.
    |
    */

    'templates' => [
        'reports.ticket-report' => [
            'format' => 'A4',
        ],
        'reports.ticket-report-quality' => [
            'format' => 'Letter',
            'margin_left' => 12.7,
            'margin_right' => 12.7,
            'margin_top' => 12.7,
            'margin_bottom' => 14,
        ],
    ],

];
