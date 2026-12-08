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

    'discount_limits' => [
        'general_admin' => '100.0000',
        'branch_manager' => '15.0000',
        'operator' => '5.0000',
        'accountant' => '0.0000',
    ],

    'inspection_photos' => [
        'disk' => 'local',
        'max_count' => 4,
        'max_kb' => 300,
        'max_dimension' => 1280,
        'jpeg_quality' => 80,
    ],
];
