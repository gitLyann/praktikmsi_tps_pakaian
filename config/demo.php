<?php

return [
    'enabled' => (bool) env('APP_DEMO_LOGIN', false),

    'password' => env('DEMO_PASSWORD', ''),

    'accounts' => [
        'pelanggan' => [
            'role' => 'pelanggan',
            'email' => env('DEMO_PELANGGAN_EMAIL', 'pelanggan@lamamora.test'),
            'name' => 'Pelanggan Demo',
            'label' => 'Pelanggan',
            'redirect' => '/toko',
        ],
        'staff' => [
            'role' => 'staff',
            'email' => env('DEMO_STAFF_EMAIL', 'staff@lamamora.test'),
            'name' => 'Staf Demo',
            'label' => 'Staf',
            'redirect' => '/staff/dashboard',
        ],
        'manager' => [
            'role' => 'admin',
            'email' => env('DEMO_MANAGER_EMAIL', 'manager@lamamora.test'),
            'name' => 'Manager Demo',
            'label' => 'Manager',
            'redirect' => '/admin/dashboard',
        ],
    ],
];
