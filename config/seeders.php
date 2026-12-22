<?php

return [
    'admin' => [
        'name' => env('ADMIN_NAME', 'System Administrator'),
        'email' => env('ADMIN_EMAIL', 'admin@example.com'),
        'password' => env('ADMIN_PASSWORD'),
    ],

    'departments' => [
        'default_password' => env('DEPARTMENT_USER_PASSWORD', 'Somfix@2026!!'),
        'sales' => [
            'name' => env('SALES_USER_NAME', 'Sales User'),
            'email' => env('SALES_USER_EMAIL', 'sales@somfix.so'),
            'password' => env('SALES_USER_PASSWORD'),
        ],
        'accounting' => [
            'name' => env('ACCOUNTING_USER_NAME', 'Accounting User'),
            'email' => env('ACCOUNTING_USER_EMAIL', 'accounting@somfix.so'),
            'password' => env('ACCOUNTING_USER_PASSWORD'),
        ],
        'operations' => [
            'name' => env('OPERATIONS_USER_NAME', 'Operations User'),
            'email' => env('OPERATIONS_USER_EMAIL', 'operations@somfix.so'),
            'password' => env('OPERATIONS_USER_PASSWORD'),
        ],
    ],
];
