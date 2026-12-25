<?php

declare(strict_types=1);

return [
    'role_permission_grouping' => [
        'pages_tab' => [
            'enabled' => true,
            'type' => 'end',
            'groups' => ['dashboard', 'report'],
        ],
        'widgets_tab' => [
            'enabled' => true,
            'type' => 'end',
            'groups' => ['table', 'stat', 'chart'],
        ],
    ],
    'initial_admin_email' => env('CENTRAL_ADMIN_EMAIL'),
    'initial_admin_password' => env('CENTRAL_ADMIN_PASSWORD'),
];
