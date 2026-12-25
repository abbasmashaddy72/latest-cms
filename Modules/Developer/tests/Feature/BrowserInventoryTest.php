<?php

declare(strict_types=1);

namespace Modules\Developer\Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Modules\Developer\Services\BrowserTestInventory;
use Tests\TestCase;

class BrowserInventoryTest extends TestCase
{
    public function test_inventory_matches_registered_panels_and_orders_every_hard_dependency_first(): void
    {
        $inventory = app(BrowserTestInventory::class)->export();
        $positions = array_flip(array_column($inventory['modules'], 'key'));
        self::assertCount(21, $positions);
        self::assertSame([], $inventory['tenant_contexts']);

        foreach ($inventory['modules'] as $module) {
            foreach (array_unique([...$module['requires'], ...$module['dependencies']]) as $dependency) {
                self::assertLessThan($positions[$module['key']], $positions[$dependency]);
            }
        }
        self::assertEqualsCanonicalizing(['central', 'cms', 'insure360', 'customer', 'sub-agent'], array_column($inventory['panels'], 'id'));

        foreach ($inventory['panels'] as $panel) {
            self::assertNotEmpty($panel['routes']);

            foreach ($panel['routes'] as $route) {
                self::assertStringStartsWith('filament.' . $panel['id'] . '.', $route['name']);
                self::assertTrue($route['module'] === 'application' || isset($positions[$route['module']]));
                self::assertSame(str_contains($route['uri'], '{'), $route['requires_record']);
            }
        }
        self::assertArrayNotHasKey('database', $inventory);
    }

    public function test_command_emits_json_without_diagnostic_console_noise(): void
    {
        self::assertSame(0, Artisan::call('browser:inventory', ['--json' => true]));
        $inventory = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(1, $inventory['schema_version']);
        self::assertCount(5, $inventory['panels']);
    }

    public function test_inventory_command_refuses_a_production_environment(): void
    {
        $this->app['env'] = 'production';
        $this->artisan('browser:inventory', ['--json' => true])->expectsOutput('Browser inventory is available only in local or testing environments.')->assertFailed();
    }

    public function test_log_capture_prerequisite_checks_real_stack_paths_levels_and_cycles(): void
    {
        config([
            'logging.default' => 'browser-stack',
            'logging.channels.browser-stack' => ['driver' => 'stack', 'channels' => ['single']],
            'logging.channels.single.level' => 'debug',
        ]);
        self::assertTrue(app(BrowserTestInventory::class)->export()['diagnostics']['debug_file_logging']);
        config(['logging.channels.single.level' => 'error']);
        self::assertFalse(app(BrowserTestInventory::class)->export()['diagnostics']['debug_file_logging']);
        config(['logging.channels.browser-stack.channels' => ['browser-stack']]);
        self::assertFalse(app(BrowserTestInventory::class)->export()['diagnostics']['debug_file_logging']);
    }
}
