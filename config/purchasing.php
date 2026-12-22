<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Approval threshold
    |--------------------------------------------------------------------------
    |
    | Purchase orders with a total above this value (in pounds) must be sent by
    | a second user who holds the "approve purchase order" permission. The buyer
    | can never be the sole approver.
    |
    */
    'approval_threshold' => (float) env('PURCHASING_APPROVAL_THRESHOLD', 5000),

    'audit_actions' => [
        'sent' => 0,
        'received' => 0,
        'cancelled' => 0,
    ],

];
