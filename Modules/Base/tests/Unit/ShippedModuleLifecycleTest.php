<?php

declare(strict_types=1);

namespace Modules\Base\Tests\Unit;

use Modules\Base\Modules\ManifestLoader;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;
use Tests\Support\RuntimeCases;

class ShippedModuleLifecycleTest extends TestCase
{
    #[DataProviderExternal(RuntimeCases::class, 'modules')]
    public function test_actual_module_dependency_order_and_cascading_disable_preserve_a_valid_catalogue(string $key): void
    {
        $root = dirname(__DIR__, 4);
        $loader = new ManifestLoader($root . '/Modules');
        $registry = $loader->load();
        $enabled = $loader->enabled($root . '/modules_statuses.json', $registry);
        $order = $registry->installationOrder([$key]);
        $positions = array_flip($order);

        foreach ($order as $module) {
            foreach ($registry->get($module)->hardDependencies() as $dependency) {
                self::assertLessThan($positions[$module], $positions[$registry->get($dependency)->key]);
            }
        }

        if (! in_array($key, $enabled, true)) {
            self::assertNotContains($key, $enabled);

            return;
        }

        $disabled = $registry->disablePlan($key, $enabled, cascade: true);
        self::assertContains($key, $disabled);
        $remaining = array_values(array_diff($enabled, $disabled));
        $registry->validateEnabled($remaining);
        self::assertNotContains($key, $remaining);
        $registry->validateEnabled($enabled);
        self::assertContains($key, $enabled);
    }
}
