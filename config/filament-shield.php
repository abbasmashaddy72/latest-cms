<?php

declare(strict_types=1);

use Filament\Pages\Dashboard;
use Modules\IAM\Models\CentralUser;

return [
    'shield_resource' => [
        'slug' => 'roles',
        'show_model_path' => false,
        'cluster' => null,
        'tabs' => [
            'pages' => true,
            'widgets' => true,
            'resources' => true,
            'custom_permissions' => true,
        ],
    ],
    'tenant_model' => null,
    'auth_provider_model' => CentralUser::class,
    'super_admin' => [
        'enabled' => true,
        'name' => 'Super Admin',
        'define_via_gate' => false,
        'intercept_gate' => 'before',
    ],
    'panel_user' => [
        'enabled' => false,
        'name' => 'panel_user',
    ],
    'permissions' => [
        'separator' => ':',
        'case' => 'snake',
        'generate' => true,
        'format_custom_permission_keys' => false,
    ],
    'policies' => [
        'path' => app_path('Policies'),
        'merge' => false,
        'generate' => false,
        'methods' => [
            'view',
            'viewAny',
            'create',
            'update',
            'delete',
            'deleteAny',
            'restore',
            'restoreAny',
            'forceDelete',
            'forceDeleteAny',
            'replicate',
            'reorder',
        ],
        'single_parameter_methods' => ['viewAny', 'create', 'deleteAny', 'forceDeleteAny', 'restoreAny', 'reorder'],
    ],
    'localization' => [
        'enabled' => false,
        'key' => 'filament-shield::filament-shield.resource_permission_prefixes_labels',
    ],
    'resources' => [
        'subject' => 'model',
        'manage' => [],
        'exclude' => [],
    ],
    'pages' => [
        'subject' => 'class',
        'prefix' => 'page',
        'exclude' => [Dashboard::class],
    ],
    'widgets' => [
        'subject' => 'class',
        'prefix' => 'widget',
        'exclude' => [],
    ],
    'custom_permissions' => [],
    'discovery' => [
        'discover_all_resources' => false,
        'discover_all_widgets' => false,
        'discover_all_pages' => false,
    ],
    'register_role_policy' => false,
];
