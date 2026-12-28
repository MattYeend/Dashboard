<?php

declare(strict_types=1);

return [

    /*
     * Fixed allow-list of expense categories. Deliberately not a table, so it
     * cannot be polluted by the Posts and Knowledge Base categories.
     */
    'categories' => [
        'travel' => 'Travel',
        'subsistence' => 'Subsistence',
        'accommodation' => 'Accommodation',
        'equipment' => 'Equipment',
        'software' => 'Software',
        'training' => 'Training',
        'office' => 'Office costs',
        'other' => 'Other',
    ],

    'payment_methods' => [
        'card' => 'Company card',
        'cash' => 'Cash',
        'bank_transfer' => 'Bank transfer',
        'other' => 'Other',
    ],

    /*
     * An expense whose total is above this figure needs at least one receipt
     * before it can be submitted. The figure is not currency converted.
     */
    'receipt_required_above' => (float) env('EXPENSE_RECEIPT_REQUIRED_ABOVE', 25.00),

];
