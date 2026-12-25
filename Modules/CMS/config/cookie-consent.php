<?php

return [
    'enabled' => env('COOKIE_CONSENT_ENABLED', true),
    'cookie_name' => 'laravel_cookie_consent',
    'cookie_lifetime' => 365 * 20,
    // 'start', 'end'
    'position' => 'end',
    'consent_button' => [
        'size' => 'sm',
        'color' => 'warning',
    ],
    'privacy_policy_button' => [
        'enabled' => true,
        'href' => '/privacy-policy',
        'size' => 'sm',
        'color' => 'gray',
        'target' => '_blank',
    ],
];
