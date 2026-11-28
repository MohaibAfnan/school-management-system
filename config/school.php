<?php

return [
    'owner_email' => env('SCHOOL_OWNER_EMAIL', 'mohaibrakshani@gmail.com'),
    'payments' => [
        'bank' => [
            'account_holder' => 'Mohaib Afnan',
            'iban' => 'PK38UNIL0109000305292764',
            'account_number' => '0805-305292764',
            'bank' => 'UBL Ameen',
            'branch' => 'Brewery Road Quetta',
            'branch_code' => '0805',
        ],
        'easypaisa' => ['account_holder' => 'Mohaib Afnan', 'phone' => '03422878830'],
    ],
    'contact' => ['phone' => '923188358361', 'email' => 'mohaibrakshani@gmail.com'],
];
