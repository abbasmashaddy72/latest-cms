<?php

declare(strict_types=1);

return [
    'trusted_proxies' => array_values(array_filter(explode(',', env('TRUSTED_PROXIES', '')))),
    'hsts' => env('SECURITY_HSTS', true),
    'csp_report_only' => env('CSP_REPORT_ONLY', false),
    'asset_origins' => array_values(array_filter(explode(',', env('CSP_ASSET_ORIGINS', '')))),
    'enabled' => env('SECURITY_ENABLED', true),
    'login_attempts' => 10,
    'request_attempts' => 300,
    'upload_max_bytes' => 20 * 1024 * 1024,
    'image_max_pixels' => 25000000,
    'scanner_required_extensions' => [
        'pdf',
        'xlsx',
        'zip',
    ],
    'scanner' => [
        'enabled' => env('CLAMAV_ENABLED', false),
        'binary' => env('CLAMAV_BINARY', '/usr/bin/clamscan'),
        'database_directory' => env('CLAMAV_DATABASE_DIRECTORY', '/var/lib/clamav'),
        'timeout_seconds' => (int) env('CLAMAV_TIMEOUT_SECONDS', 60),
    ],
    'operational_retention_days' => 90,
    'quarantine_retention_days' => 7,
    'informational_delivery' => 'Off',
];
