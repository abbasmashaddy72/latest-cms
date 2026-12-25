<?php

declare(strict_types=1);

return [
    // Policy/lead foreign keys require CRM's lead schema, without granting CRM access.
    'schema_dependencies' => [
        // Shared commission rules reference motor lookup tables for every insurance line.
        'incore' => ['motor'],
        // The enabled infrastructure Portal uses InCore's customer/sub-agent identity tables.
        'portal' => ['incore'],
        'motor' => ['crm'],
        'health' => ['crm'],
        'life' => ['crm'],
        'sme' => ['crm'],
    ],
    // Explicit ownership for shared, module-owned tables only.
    'ownership' => [
        'Modules/Tenant/database/migrations/2026_10_20_150000_create_demo_data_management_tables.php' => 'both',
        'Modules/Acct/database/migrations/2026_10_07_121207_create_subscription_payments_table.php' => 'central',
        'Modules/Filament/database/migrations/2026_10_12_150001_create_dashboard_global_layouts_table.php' => 'central',
    ],
];
