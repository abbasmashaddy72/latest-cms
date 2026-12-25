<?php

use Modules\IAM\Models\CentralUser;
use Modules\IAM\Models\TenantUser;
use Tapp\FilamentAuthenticationLog\Resources\AuthenticationLogResource;

return [
    'resources' => ['AutenticationLogResource' => AuthenticationLogResource::class],
    'authenticable-resources' => [
        CentralUser::class,
        TenantUser::class,
    ],
    'authenticatable' => [
        'field-to-display' => 'name',
        'resource-page' => 'edit',
    ],
    'navigation' => [
        'authentication-log' => [
            'register' => true,
            'sort' => 1,
            'icon' => 'ri-shield-user-line',
        ],
    ],
    'sort' => [
        'column' => 'login_at',
        'direction' => 'desc',
    ],
];
