<?php

return [
    'app_name' => (string) env('APP_NAME', 'CODEXAL'),

    'branding' => [
        'default_primary_color' => '#1D4ED8',
        'cache_key' => 'codexal:company_settings:branding',
        'logo_max_kb' => 2048,
        'logo_max_dimension' => 1024,
    ],

    'bootstrap_admin' => [
        'name' => (string) env('CODEXAL_BOOTSTRAP_ADMIN_NAME', 'Administrador General'),
        'email' => (string) env('CODEXAL_BOOTSTRAP_ADMIN_EMAIL', 'admin@codexal.local'),
        'password' => env('CODEXAL_BOOTSTRAP_ADMIN_PASSWORD'),
    ],
];
