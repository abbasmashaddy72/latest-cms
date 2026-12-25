<?php

declare(strict_types=1);

namespace Modules\Base\Tests\Unit;

use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class MigrationSourceAuditTest extends TestCase
{
    public static function sourceCases(): array
    {
        return [
            'create name without table suffix' => [
                ['database/migrations/2026_11_03_000001_create_example_records.php' => '<?php Schema::create("example_records", function () {});'],
                0,
                null,
            ],
            'unreviewed additive migration' => [
                ['database/migrations/2026_11_03_000001_add_secret_to_records.php' => '<?php Schema::table("records", function () {});'],
                1,
                'Unexpected migration filename:',
            ],
            'modified reviewed Grid upgrade' => [
                ['Modules/InCore/database/migrations/tenant/2026_11_27_022819_add_grid_source_to_commissions_table.php' => '<?php Schema::table("commissions", function () {});'],
                1,
                'Unexpected migration filename:',
            ],
            'unreviewed alteration in create file' => [
                ['database/migrations/2026_11_03_000001_create_example_records.php' => '<?php Schema::create("example_records", function () {}); Schema::table("records", function () {});'],
                1,
                'Historical/SQL alteration requires inspection:',
            ],
            'duplicate migration name' => [
                [
                    'database/migrations/2026_11_03_000001_create_example_records.php' => '<?php Schema::create("example_records", function () {});',
                    'Modules/Example/database/migrations/2026_11_03_000001_create_example_records.php' => '<?php Schema::create("other_records", function () {});',
                ],
                1,
                'Duplicate migration name:',
            ],
        ];
    }

    public function test_repository_inventory_accepts_create_migrations_and_reviewed_grid_upgrades_without_duplicate_names(): void
    {
        [$exit, $report] = $this->audit(base_path());

        self::assertSame([], $report['issues']);
        self::assertSame(0, $exit);
        self::assertSame([
            'Modules/InCore/database/migrations/2026_11_27_153158_add_header_signature_to_commission_grid_mappings_table.php',
            'Modules/InCore/database/migrations/2026_12_06_044426_remove_external_grid_code_from_insurance_companies_table.php',
            'Modules/InCore/database/migrations/2026_12_10_000002_restore_grid_company_code_on_insurance_companies_table.php',
            'Modules/InCore/database/migrations/tenant/2026_11_12_181952_add_commission_bundle_id_to_commission_import_rows_table.php',
            'Modules/InCore/database/migrations/tenant/2026_11_27_022819_add_grid_source_to_commissions_table.php',
            'Modules/InCore/database/migrations/tenant/2026_11_27_133000_add_tp_percentage_to_commissions_table.php',
            'Modules/InCore/database/migrations/tenant/2026_11_27_153931_add_registration_state_to_commissions_table.php',
            'Modules/InCore/database/migrations/tenant/2026_12_05_000001_add_code_to_agents_and_sub_agents_tables.php',
            'Modules/InCore/database/migrations/tenant/2026_12_06_043855_add_ncb_to_commissions_table.php',
            'Modules/InCore/database/migrations/tenant/2026_12_06_050000_add_custom_mappings_to_commission_grid_client_mappings_table.php',
            'Modules/InCore/database/migrations/tenant/2026_12_07_000001_add_ncb_range_to_commissions_table.php',
            'Modules/InCore/database/migrations/tenant/2026_12_08_000001_add_commission_fields_to_policy_tables.php',
            'Modules/InCore/database/migrations/tenant/2026_12_10_000001_make_flow_type_nullable_on_commissions_table.php',
            'Modules/InMotor/database/migrations/2026_11_27_153951_add_import_aliases_to_rto_states_table.php',
            'Modules/InMotor/database/migrations/tenant/2026_11_27_153944_add_registration_state_to_commission_bundles_table.php',
            'Modules/InMotor/database/migrations/tenant/2026_12_08_000001_add_commission_tp_fields_to_motor_policies_table.php',
            'Modules/InMotor/database/migrations/tenant/2026_12_10_000001_make_flow_type_nullable_on_commission_bundles_table.php',
            'Modules/InMotor/database/migrations/tenant/2026_12_13_022702_add_parent_id_to_capacities_table.php',
            'Modules/Tenant/database/migrations/2026_12_06_044429_remove_external_grid_credentials_from_tenants_table.php',
            'Modules/Tenant/database/migrations/2026_12_06_185139_add_policy_actor_id_to_workbook_imports_table.php',
            'Modules/Tenant/database/migrations/2026_12_10_000002_restore_insurance_grid_columns_on_tenants_table.php',
        ], $report['recognized_upgrade_migrations']);
        self::assertSame($report['migrations'], $report['unique_names']);
    }

    #[DataProvider('sourceCases')]
    public function test_source_audit_preserves_review_and_collision_guards(array $files, int $exit, ?string $issue): void
    {
        $directory = sys_get_temp_dir() . '/insure360-migration-audit-' . bin2hex(random_bytes(8));

        try {
            $files = [
                ...$files,
                'scripts/verification/audit_migrations.php' => file_get_contents(base_path('scripts/verification/audit_migrations.php')),
                'scripts/support/glob.php' => file_get_contents(base_path('scripts/support/glob.php')),
            ];
            foreach ($files as $path => $source) {
                File::ensureDirectoryExists(dirname($directory . '/' . $path), 0700);
                file_put_contents($directory . '/' . $path, $source);
            }

            [$actualExit, $report] = $this->audit($directory);

            self::assertSame($exit, $actualExit);
            if ($issue === null) {
                self::assertSame([], $report['issues']);
            } else {
                self::assertStringContainsString($issue, implode("\n", $report['issues']));
            }
        } finally {
            File::deleteDirectory($directory);
        }
    }

    /** @return array{int, array<string, mixed>} */
    private function audit(string $directory): array
    {
        $process = new Process([PHP_BINARY, $directory . '/scripts/verification/audit_migrations.php', '--json'], $directory);
        $exit = $process->run();

        return [$exit, json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR)];
    }
}
