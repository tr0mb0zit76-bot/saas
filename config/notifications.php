<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Approval notification routing
    |--------------------------------------------------------------------------
    */

    // Fallback to admins and supervisors when no department approver is configured.
    'approval_include_admins' => (bool) env('NOTIFICATIONS_APPROVAL_INCLUDE_ADMINS', true),

    'approval_kinds' => [
        'order_document_approval',
        'contractor_limit_approval',
    ],

];
