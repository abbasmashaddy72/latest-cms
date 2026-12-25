<?php

declare(strict_types=1);

return [
    'documentation' => [
        'pages' => [
            [
                'key' => 'ux-help-authoring',
                'source' => 'resources/docs/kt/how-to/ux-help.md',
                'title' => 'Contextual UX Help authoring',
                'audience' => 'internal',
                'permission' => 'view_documentation',
            ],
            [
                'key' => 'overview',
                'source' => 'resources/docs/kt/shared/overview.md',
                'title' => 'Project Overview',
            ],
            [
                'key' => 'architecture',
                'source' => 'resources/docs/kt/shared/architecture.md',
                'title' => 'Architecture and application boundaries',
            ],
            [
                'key' => 'installation',
                'source' => 'resources/docs/kt/shared/installation.md',
                'title' => 'Development environment and installation',
            ],
            [
                'key' => 'dependency-map',
                'source' => 'resources/docs/kt/shared/dependency-map.md',
                'title' => 'Module dependencies and learning paths',
            ],
            [
                'key' => 'developer-how-to',
                'source' => 'resources/docs/kt/how-to/index.md',
                'title' => 'Developer how-to guides',
            ],
            [
                'key' => 'how-to-modules',
                'source' => 'resources/docs/kt/how-to/modules.md',
                'title' => 'Create and register a module',
            ],
            [
                'key' => 'how-to-data',
                'source' => 'resources/docs/kt/how-to/data.md',
                'title' => 'Models, migrations, seeders and relationships',
            ],
            [
                'key' => 'how-to-filament',
                'source' => 'resources/docs/kt/how-to/filament.md',
                'title' => 'Filament 5 and Livewire 4',
            ],
            [
                'key' => 'how-to-permissions',
                'source' => 'resources/docs/kt/how-to/permissions.md',
                'title' => 'Permissions, availability and settings',
            ],
            [
                'key' => 'how-to-processing',
                'source' => 'resources/docs/kt/how-to/processing.md',
                'title' => 'Tenant-aware jobs, reports and integrations',
            ],
            [
                'key' => 'how-to-cms',
                'source' => 'resources/docs/kt/how-to/cms.md',
                'title' => 'CMS Vue, sections, blocks and assets',
            ],
            [
                'key' => 'command-reference',
                'source' => 'resources/docs/kt/reference/command-reference.md',
                'title' => 'Consolidated Command Reference',
            ],
            [
                'key' => 'framework-commands',
                'source' => 'resources/docs/kt/reference/framework-commands.md',
                'title' => 'Framework and package commands',
            ],
            [
                'key' => 'project-scripts',
                'source' => 'resources/docs/kt/reference/project-scripts.md',
                'title' => 'Composer, npm and standalone scripts',
            ],
            [
                'key' => 'testing',
                'source' => 'resources/docs/kt/testing/backend.md',
                'title' => 'Backend and module testing',
            ],
            [
                'key' => 'browser-testing',
                'source' => 'resources/docs/kt/testing/browser.md',
                'title' => 'Module browser testing',
            ],
            [
                'key' => 'troubleshooting',
                'source' => 'resources/docs/kt/troubleshooting/index.md',
                'title' => 'Troubleshooting and debugging',
            ],
            [
                'key' => 'documentation-maintenance',
                'source' => 'resources/docs/kt/reference/documentation-maintenance.md',
                'title' => 'Documentation maintenance',
            ],
            [
                'key' => 'logging-standard',
                'source' => 'resources/docs/kt/reference/logging-standard.md',
                'title' => 'Operational logging standard',
            ],
            [
                'key' => 'operational-logging',
                'source' => 'resources/docs/kt/reference/operational-logging.md',
                'title' => 'Operational logging controls',
            ],
            [
                'key' => 'database-module-schemas',
                'source' => 'resources/docs/kt/reference/database-module-schemas.md',
                'title' => 'Database module schemas',
            ],
            [
                'key' => 'platform-email-and-action-defaults',
                'source' => 'resources/docs/kt/reference/platform-email-and-action-defaults.md',
                'title' => 'Platform email and action defaults',
            ],
            [
                'key' => 'operations',
                'source' => 'docs/product/operations.md',
                'title' => 'Operations',
                'audience' => 'operations',
                'permission' => 'view_documentation_operations',
            ],
        ],
        'legacy_pages' => array_map(static fn (string $file): string => pathinfo($file, PATHINFO_FILENAME), glob(resource_path('docs/1.0/*.md')) ?: []),
    ],
    'scaffolding' => [
        'reserved_keys' => [
            'in_marine',
            'inmarine',
            'marine',
        ],
        'plugin' => [
            'requires' => [
                'filament',
            ],
            'directories' => [
                'app/Filament/Resources',
                'app/Filament/Pages',
                'app/Filament/Widgets',
            ],
            'files' => [
                'Modules/Filament/stubs/module/plugin.stub' => 'app/Plugins/{{name}}Plugin.php',
                'Modules/Filament/stubs/module/resource.stub' => 'stubs/resource.stub',
            ],
        ],
    ],
    'standards' => [
        'morph_aliases' => [
            'App\Models\Central\Country',
            'App\Models\Central\State',
            'App\Models\Central\City',
            'App\Models\DynamicAttribute',
            'App\Models\DynamicAttributeValue',
        ],
        'exceptions' => [
            'Modules/Tenant/app/Models/WorkbookImport.php' => [
                'model-table' => 'Central workbook control-plane migrations and foreign keys retain workbook_imports. The explicit name preserves existing tenant-scoped import history instead of inferring workbook_imports.',
            ],
            'Modules/Tenant/app/Models/WorkbookImportRow.php' => [
                'model-table' => 'Central workbook control-plane rows retain workbook_import_rows and its import_id foreign key to workbook_imports. The explicit name preserves encrypted row history and retry continuity.',
            ],
            'Modules/InSME/app/Models/SmeClaim.php' => [
                'model-table' => 'SME acronym pluralization would infer sme_claims. The retained, migration-owned table is sme_claims; the explicit name preserves insurance registry and claim history compatibility.',
            ],
            'Modules/InSME/app/Models/SmeLead.php' => [
                'model-table' => 'SME acronym pluralization would infer sme_leads. The retained, migration-owned table is sme_leads; the explicit name preserves insurance line lead routing.',
            ],
            'Modules/InSME/app/Models/SmePolicy.php' => [
                'model-table' => 'SME acronym pluralization would infer sme_policies. The retained, migration-owned table is sme_policies; the explicit name preserves claims, renewals, imports and financial history.',
            ],
            'Modules/IAM/app/Models/BaseUser.php' => [
                'model-table' => 'IAM base identity maps to the established shared users schema.',
            ],
            'Modules/IAM/app/Models/CentralUser.php' => [
                'model-table' => 'Central connection discriminator shares the users table name; databases isolate identity.',
            ],
            'Modules/IAM/app/Models/TenantUser.php' => [
                'model-table' => 'Tenant connection discriminator shares the users table name; databases isolate identity.',
            ],
            'Modules/IAM/database/migrations/2026_10_04_000013_create_breezy_sessions_table.php' => [
                'foreign-key:authenticatable_id' => 'Framework polymorphic authentication identity spans guards and model owners; no single FK is valid.',
            ],
            'Modules/IAM/database/migrations/2026_10_04_000000_create_users_table.php' => [
                'foreign-key:branch_id' => 'Optional central users have no tenant branch table. Tenant branch identity is adapter-owned and validated in the active tenant.',
            ],
            'Modules/IAM/database/migrations/2026_10_04_000105_create_sessions_table.php' => [
                'foreign-type:user_id' => 'Framework session compatibility uses retained unsigned 64-bit user keys and an explicit users FK.',
            ],
            'Modules/IAM/database/migrations/2026_10_06_150000_create_authorization_scopes_table.php' => [
                'foreign-key:branch_id' => 'Opaque business-unit identity is supplied by a validated hierarchy adapter; IAM must not own a business-unit FK.',
            ],
            'Modules/Tenant/database/migrations/2026_10_04_000069_create_tenants_table.php' => [
                'foreign-type:country_id' => 'Stable Base geography IDs are unsigned 32-bit; explicit single/composite central FKs enforce hierarchy. foreignId would incorrectly widen these references.',
                'foreign-type:state_id' => 'Stable Base geography IDs are unsigned 32-bit; explicit single/composite central FKs enforce hierarchy. foreignId would incorrectly widen these references.',
                'foreign-type:city_id' => 'Stable Base geography IDs are unsigned 32-bit; explicit single/composite central FKs enforce hierarchy. foreignId would incorrectly widen these references.',
            ],
            'Modules/Tenant/database/migrations/2026_10_04_000108_create_tenant_branches_table.php' => [
                'foreign-type:country_id' => 'Stable Base geography IDs are unsigned 32-bit; explicit single/composite central FKs enforce hierarchy. foreignId would incorrectly widen these references.',
                'foreign-type:state_id' => 'Stable Base geography IDs are unsigned 32-bit; explicit single/composite central FKs enforce hierarchy. foreignId would incorrectly widen these references.',
                'foreign-type:city_id' => 'Stable Base geography IDs are unsigned 32-bit; explicit single/composite central FKs enforce hierarchy. foreignId would incorrectly widen these references.',
            ],
            'Modules/Base/database/migrations/2026_10_03_230005_create_cities_table.php' => [
                'foreign-type:state_id' => 'Stable states.id is unsigned 32-bit; explicit simple/composite FKs enforce state/country consistency.',
                'foreign-type:country_id' => 'Stable countries.id is unsigned 32-bit; the geography constraint migration enforces it.',
                'foreign-key:parent_id' => 'Source administrative hierarchy metadata has no declared local parent relation; it is not an application authorization hierarchy.',
            ],
            'Modules/Base/database/migrations/2026_10_03_230003_create_countries_table.php' => [
                'foreign-type:region_id' => 'Stable regions.id is unsigned 32-bit; explicit geography FKs enforce it.',
                'foreign-type:subregion_id' => 'Stable subregions.id is unsigned 32-bit; explicit geography FKs enforce region consistency.',
            ],
            'Modules/Base/database/migrations/2026_10_03_230004_create_states_table.php' => [
                'foreign-type:country_id' => 'Stable countries.id is unsigned 32-bit; explicit geography FKs enforce it.',
                'foreign-key:parent_id' => 'Imported administrative hierarchy metadata has no declared local Eloquent parent relation.',
            ],
            'Modules/Base/database/migrations/2026_10_03_230002_create_subregions_table.php' => [
                'foreign-type:region_id' => 'Stable regions.id is unsigned 32-bit; an explicit FK is enforced.',
            ],
            'Modules/Base/database/migrations/2026_10_03_230006_create_postcodes_table.php' => [
                'foreign-type:country_id' => 'Reference identity is unsigned 32-bit; country FK is enforced.',
                'foreign-type:state_id' => 'Reference identity is unsigned 32-bit; nullable state and composite country FKs are enforced.',
                'foreign-type:city_id' => 'Reference identity is unsigned 32-bit; nullable city and composite geography FKs are enforced.',
            ],
            'Modules/Base/database/migrations/2026_10_04_000025_create_dynamic_attribute_tables.php' => [
                'foreign-key:valuable_id' => 'Polymorphic owner identity spans owned models; a single-table FK would be invalid.',
                'foreign-key:attributable_id' => 'Polymorphic owner identity spans owned models; a single-table FK would be invalid.',
            ],
            'Modules/Base/database/migrations/2026_10_04_000038_create_locations_table.php' => [
                'foreign-key:locatable_id' => 'Polymorphic location history references different model owners; no single-table FK is possible.',
            ],
        ],
    ],
];
