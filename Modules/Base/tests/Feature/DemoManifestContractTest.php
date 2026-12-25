<?php

declare(strict_types=1);

namespace Modules\Base\Tests\Feature;

use Modules\Base\Modules\ManifestLoader;
use Tests\TestCase;

class DemoManifestContractTest extends TestCase
{
    public function test_demo_metadata_uses_one_consistent_context_scoped_key(): void
    {
        $registered = (new ManifestLoader(base_path('Modules')))->load();
        self::assertCount(21, $registered->all());

        foreach (glob(base_path('Modules/*/module.json')) as $path) {
            $manifest = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
            self::assertArrayNotHasKey('demo_datasets', $manifest, $path);
            self::assertArrayNotHasKey('platform_demo_seeders', $manifest, $path);

            if (isset($manifest['demo'])) {
                self::assertEmpty(array_diff(array_keys($manifest['demo']), ['tenant', 'central']), $path);
            }
        }
    }

    public function test_module_test_fixtures_are_owned_by_the_responsible_module(): void
    {
        foreach (['Base', 'IAM', 'Tenant', 'Acct', 'InCore', 'CRM', 'HRM'] as $module) {
            self::assertFileExists(base_path("Modules/{$module}/tests/Support/RecordDefaults.php"));
        }

        $source = file_get_contents(base_path('tests/Support/TestRecordSeeder.php'));
        self::assertStringNotContainsString('use Modules\\Acct\\Models', $source);
        self::assertStringNotContainsString('use Modules\\HRM\\Models', $source);
    }
}
