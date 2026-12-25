<?php

return [
    'enabled' => env('FIREWALL_ENABLED', true),
    'cache_store' => env('CACHE_STORE', 'database'),
    'firewall' => [
        'max_attempts' => env('FIREWALL_MAX_ATTEMPTS', 300),
        'whitelist' => explode(',', env('FIREWALL_WHITELIST', '127.0.0.1')),
    ],
];
