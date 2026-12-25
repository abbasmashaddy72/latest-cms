<?php

declare(strict_types=1);

namespace Modules\Developer\Tests\Unit;

use Modules\Tenant\Providers\Internal\FilamentSettingsServiceProvider;
use ReflectionClass;
use Tests\TestCase;

class NavigationProviderSourceContractTest extends TestCase
{
    public function test_settings_provider_uses_its_actual_namespace(): void
    {
        self::assertTrue(class_exists(FilamentSettingsServiceProvider::class));
        $source = file_get_contents(base_path('bootstrap/providers.php'));
        self::assertIsString($source);
        self::assertStringContainsString(
            'use Modules\\Tenant\\Providers\\Internal\\FilamentSettingsServiceProvider;',
            $source,
        );
        self::assertStringContainsString('FilamentSettingsServiceProvider::class', $source);
        self::assertStringEndsWith(
            'Modules/Tenant/app/Providers/Internal/FilamentSettingsServiceProvider.php',
            str_replace('\\', '/', (new ReflectionClass(FilamentSettingsServiceProvider::class))->getFileName()),
        );
    }
}
