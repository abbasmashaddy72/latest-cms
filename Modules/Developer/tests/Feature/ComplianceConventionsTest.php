<?php

declare(strict_types=1);

namespace Modules\Developer\Tests\Feature;

use Modules\Developer\Services\ComplianceConventions;
use Modules\Developer\Services\ComplianceReport;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ComplianceConventionsTest extends TestCase
{
    public static function typedConstraintCases(): array
    {
        return [
            'same central table' => ['central', 'central', 'receipts', 'user_id', true],
            'same tenant table' => ['tenant', 'tenant', 'receipts', 'user_id', true],
            'shared constraint covers central' => ['central', 'both', 'receipts', 'user_id', true],
            'shared constraint covers both' => ['both', 'both', 'receipts', 'user_id', true],
            'wrong database' => ['central', 'tenant', 'receipts', 'user_id', false],
            'shared table needs both databases' => ['both', 'central', 'receipts', 'user_id', false],
            'wrong table' => ['central', 'central', 'other_receipts', 'user_id', false],
            'wrong column' => ['central', 'central', 'receipts', 'other_id', false],
            'unresolved table cannot lend a constraint' => ['central', 'central', 'dynamic', 'user_id', false],
        ];
    }

    #[DataProvider('typedConstraintCases')]
    public function test_typed_constraints_respect_additive_table_column_and_database_ownership(string $createScope, string $constraintScope, string $table, string $column, bool $accepted): void
    {
        $directory = storage_path('framework/testing/typed-constraint-' . bin2hex(random_bytes(6)));
        mkdir($directory, 0700, true);
        $create = $directory . '/2026_10_09_000001_create_receipts.php';
        $additive = $directory . '/2026_10_09_000002_add_receipt_constraint.php';
        file_put_contents($create, '<?php Schema::create("receipts", function ($table) { $table->foreignId("user_id"); });');
        $target = $table === 'dynamic' ? '$tableName' : '"' . $table . '"';
        file_put_contents($additive, '<?php Schema::table(' . $target . ', function ($table) { $table->foreign("' . $column . '")->references("id")->on("users"); });');

        try {
            $findings = app(ComplianceConventions::class)->inspectMigrations([$create => $createScope, $additive => $constraintScope]);
            self::assertSame(! $accepted, in_array('AC-FK-TYPED-UNCONSTRAINED:USER_ID', array_column($findings, 'rule_id'), true));
            self::assertContains('AC-FK-TYPED-UNCONSTRAINED:USER_ID', array_column(app(ComplianceConventions::class)->inspectMigrations([$create => $createScope]), 'rule_id'));
        } finally {
            app('files')->deleteDirectory($directory);
        }
    }

    public function test_secret_and_diagnostic_defaults_have_bad_and_corrected_sources(): void
    {
        $checker = app(ComplianceConventions::class);
        $bad = '<?php return ["password" => "fixture-secret-long", "diagnostics" => ["enabled" => env("DIAGNOSTICS", true)]];';
        self::assertContains('AC-SECRET-LITERAL', array_column($checker->inspectSource($bad, 'Modules/Base/config/config.php', 'base'), 'rule_id'));
        self::assertContains('AC-DIAGNOSTIC-DEFAULT', array_column($checker->inspectSource($bad, 'Modules/Base/config/config.php', 'base'), 'rule_id'));
        $good = '<?php return ["password" => env("SECRET"), "diagnostics" => ["enabled" => env("DIAGNOSTICS", false)]];';
        self::assertSame([], $checker->inspectSource($good, 'Modules/Base/config/config.php', 'base'));
        $rules = '<?php validator($data, ["password" => "nullable|string|min:12"]);';
        self::assertNotContains('AC-SECRET-LITERAL', array_column($checker->inspectSource($rules, 'Modules/Payment/app/Actions/Fixture.php', 'payment'), 'rule_id'));
    }

    public function test_stale_relative_documentation_link_is_clean_when_corrected(): void
    {
        $checker = app(ComplianceConventions::class);
        self::assertContains('AC-DOCS-LINK', array_column($checker->inspectMarkdown('[Missing](missing-fixture.md)', module_path('Developer', 'README.md'), 'developer'), 'rule_id'));
        self::assertSame([], $checker->inspectMarkdown('[Overview](docs/overview.md)', module_path('Developer', 'README.md'), 'developer'));
    }

    public function test_duplicate_widget_and_public_kt_are_detected(): void
    {
        $manifest = json_decode(file_get_contents(module_path('Developer', 'module.json')), true, 32, JSON_THROW_ON_ERROR);
        $manifest['surfaces']['widgets'][] = $manifest['surfaces']['widgets'][0];
        $manifest['documentation'][0]['key'] = 'developer-kt';
        $manifest['documentation'][0]['audience'] = 'public';
        $bad = app(ComplianceConventions::class)->inspectModule(module_path('Developer'), $manifest);
        self::assertContains('AC-WIDGET-DUPLICATE', array_column($bad, 'rule_id'));
        self::assertContains('AC-DOCS-PRIVATE', array_column($bad, 'rule_id'));
        array_pop($manifest['surfaces']['widgets']);
        $manifest['documentation'][0]['audience'] = 'internal';
        $good = app(ComplianceConventions::class)->inspectModule(module_path('Developer'), $manifest);
        self::assertNotContains('AC-WIDGET-DUPLICATE', array_column($good, 'rule_id'));
        self::assertNotContains('AC-DOCS-PRIVATE', array_column($good, 'rule_id'));
    }

    public function test_invalid_grouped_surface_schema_is_reported(): void
    {
        $checker = app(ComplianceConventions::class);
        $manifest = json_decode(file_get_contents(module_path('Developer', 'module.json')), true, 32, JSON_THROW_ON_ERROR);
        $manifest['surfaces']['widgets'] = 'not-a-list';
        $findings = $checker->inspectModule(module_path('Developer'), $manifest);
        self::assertContains('AC-SURFACE-SCHEMA', array_column($findings, 'rule_id'));
    }

    public function test_duplicate_migration_is_scoped_to_the_database_context(): void
    {
        $central = module_path('InCore', 'database/migrations/2024_07_01_000522_create_insurance_companies_table.php');
        $tenant = module_path('InCore', 'database/migrations/tenant/2026_10_04_000034_create_insurance_companies_table.php');
        $checker = app(ComplianceConventions::class);
        self::assertContains('AC-MIGRATION-DUPLICATE', array_column($checker->inspectMigrations([$central => 'tenant', $tenant => 'tenant']), 'rule_id'));
        self::assertSame([], $checker->inspectMigrations([$central => 'central', $tenant => 'tenant']));
    }

    public function test_shared_migrations_detect_duplicates_in_each_database_and_reject_unknown_scope(): void
    {
        $central = module_path('InCore', 'database/migrations/2024_07_01_000522_create_insurance_companies_table.php');
        $tenant = module_path('InCore', 'database/migrations/tenant/2026_10_04_000034_create_insurance_companies_table.php');
        $checker = app(ComplianceConventions::class);
        $shared = $checker->inspectMigrations([$central => 'both', $tenant => 'tenant']);
        self::assertContains('AC-MIGRATION-DUPLICATE', array_column($shared, 'rule_id'));
        self::assertContains('AC-MIGRATION-SCOPE', array_column($checker->inspectMigrations([$central => 'unknown']), 'rule_id'));
    }

    public function test_duplicate_migration_names_are_detected_even_when_tables_and_scopes_differ(): void
    {
        $directory = storage_path('framework/testing/migration-name-' . bin2hex(random_bytes(6)));
        mkdir($directory, 0700, true);
        mkdir($directory . '/a');
        mkdir($directory . '/b');
        $name = '2026_10_08_130001_example.php';
        file_put_contents($directory . '/a/' . $name, '<?php Schema::create("fixture_a", function ($table) {});');
        file_put_contents($directory . '/b/' . $name, '<?php Schema::create("fixture_b", function ($table) {});');

        try {
            $findings = app(ComplianceConventions::class)->inspectMigrations([$directory . '/a/' . $name => 'central', $directory . '/b/' . $name => 'tenant']);
            self::assertContains('AC-MIGRATION-NAME-DUPLICATE', array_column($findings, 'rule_id'));
        } finally {
            app('files')->deleteDirectory($directory);
        }
    }

    public function test_widget_ui_only_authority_requires_review_and_shared_concern_clears_it(): void
    {
        $checker = app(ComplianceConventions::class);
        $bad = '<?php class Widget { public static function canView(): bool { return true; } }';
        self::assertContains('AC-WIDGET-BACKEND-REVIEW', array_column($checker->inspectSource($bad, 'Modules/Acct/app/Filament/Widgets/Fixture.php', 'acct'), 'rule_id'));
        $good = '<?php class Widget { use AuthorizesWidget; }';
        self::assertNotContains('AC-WIDGET-BACKEND-REVIEW', array_column($checker->inspectSource($good, 'Modules/Acct/app/Filament/Widgets/Fixture.php', 'acct'), 'rule_id'));
    }

    public function test_notification_required_off_duplicate_and_missing_owner_policies_are_detected(): void
    {
        $checker = app(ComplianceConventions::class);
        $flow = [
            'id' => 'fixture',
            'owner' => 'Comms',
            'required' => true,
            'mode' => 'Off',
            'recipient_strategy' => 'Current authorized account',
            'channels' => ['email'],
            'audit_fields' => ['operation_key'],
        ];
        self::assertContains('AC-NOTIFICATION-CATALOGUE', array_column($checker->inspectNotificationCatalogue(['flows' => [$flow]]), 'rule_id'));
        $flow['mode'] = 'Immediate';
        self::assertSame([], $checker->inspectNotificationCatalogue(['flows' => [$flow]]));
        self::assertContains('AC-NOTIFICATION-CATALOGUE', array_column($checker->inspectNotificationCatalogue(['flows' => [$flow, $flow]]), 'rule_id'));
        unset($flow['owner']);
        self::assertContains('AC-NOTIFICATION-CATALOGUE', array_column($checker->inspectNotificationCatalogue(['flows' => [$flow]]), 'rule_id'));
    }

    public function test_unknown_and_critical_findings_cannot_be_hidden_by_category_labels(): void
    {
        $summary = app(ComplianceReport::class);
        $report = [
            'generated_at' => now()->toIso8601String(),
            'source_hash' => str_repeat('a', 64),
            'categories' => ['tenancy' => ['status' => 'unknown'], 'ownership' => ['status' => 'static_checked']],
            'findings' => [ComplianceReport::finding('fixture', 'ownership', 'CRITICAL', 'base', 'fixture.php', 'Reverse business import')],
        ];
        $bad = $summary->summarize($report);
        self::assertSame('incomplete', $bad['verdict']);
        self::assertSame('failed', $bad['categories']['ownership']['status']);
        self::assertSame(1, $bad['blocking_count']);
        $report['findings'] = [];
        self::assertSame('incomplete', $summary->summarize($report)['verdict']);
        $report['categories']['tenancy']['status'] = 'evidence_attached';
        self::assertSame('ready_for_acceptance', $summary->summarize($report)['verdict']);
        self::assertCount(1, $summary->compare($bad, $report)['added']);
    }
}
