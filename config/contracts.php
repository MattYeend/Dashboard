<?php

declare(strict_types=1);

return [

    /*
     * Fixed allow-list of billing frequencies.
     */
    'billing_frequencies' => [
        'one_off' => 'One off',
        'monthly' => 'Monthly',
        'quarterly' => 'Quarterly',
        'annually' => 'Annually',
    ],

    /*
     * Days of notice applied when a new contract does not state any.
     */
    'default_notice_period_days' => 30,

];
