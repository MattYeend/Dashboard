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

];
