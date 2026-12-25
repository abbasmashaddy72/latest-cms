<?php

declare(strict_types=1);

return [
    'central_connection' => env('DB_CONNECTION', 'sqlite'),
    'central_timezone' => env('APP_TIMEZONE', 'UTC'),
    'geography_connection' => env('BASE_GEOGRAPHY_CONNECTION', 'geography'),
    'identity_hash_key' => env('BASE_IDENTITY_HASH_KEY'),
    'demo_records_per_line' => (int) env('BASE_DEMO_RECORDS_PER_LINE', 8),
    'demo_counts' => [
        // Accounting
        'parties' => 16,

        // CRM
        'leads' => 16,

        // Insurance Core
        'agents' => 5,
        'broker_companies' => 4,
        'customers' => 32,
        'sub_agents' => 8,

        // Health Insurance
        'health_claims' => 3,
        'health_policy_members' => 12,
        'health_policies' => 8,

        // Life Insurance
        'life_claims' => 3,
        'life_policies' => 8,

        // Motor Insurance
        'commission_bundles' => 4,
        'motor_claims' => 3,
        'motor_policies' => 8,
        'vehicles' => 16,

        // SME Insurance
        'sme_claims' => 3,
        'sme_policies' => 8,
    ],
];
