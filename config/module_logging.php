<?php

declare(strict_types=1);

// Routine operational logging uses DIAGNOSTICS_ENABLED and DIAGNOSTICS_LEVEL.
// Modify categories in PHP config only. Required errors are never silenced.
return [
    'categories' => [
        'imports' => true,
        'seeders' => false,
        'settings' => true,
        'issues' => true,
        'mail' => true,
        'provisioning' => true,
        'payments' => true,
        'security' => true,
        'jobs' => true,
        'permissions' => true,
        'monitoring' => true,
        'automation' => true,
        'publishing' => true,
        'cleanup' => true,
        'documents' => true,
        'issue_pipeline' => true,
        'services' => true,
    ],
];
