<?php

declare(strict_types=1);

return [
    'disk' => (string) env('BACKUP_DISK', 'backups'),

    'directory' => (string) env('BACKUP_DIRECTORY', 'codexal'),

    'retention_days' => max(1, (int) env('BACKUP_RETENTION_DAYS', 14)),

    'max_backups' => max(1, (int) env('BACKUP_MAX_FILES', 30)),

    'dump_binary_path' => (string) env('BACKUP_DB_DUMP_BINARY_PATH', ''),

    'mysql_binary' => (string) env('BACKUP_MYSQL_BINARY', ''),

    'dump_timeout_seconds' => max(30, (int) env('BACKUP_DUMP_TIMEOUT', 300)),

    'include_private_path' => storage_path('app/private'),

    'include_public_path' => storage_path('app/public'),

    'exclude_relative_prefixes' => [
        'imports/staging',
    ],

    'restore_temp_root' => storage_path('app/restore-verify'),
];
