<?php

declare(strict_types=1);

namespace Modules\Developer\Tests\Unit;

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Log\Context\Repository;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\ServiceProvider;
use Modules\Base\Modules\ManifestLoader;
use Modules\Base\Modules\ModuleRegistry;
use Modules\Base\Modules\ModuleServiceProvider;
use Modules\Comms\Providers\Internal\CommsSettingsServiceProvider;
use Modules\Tenant\Providers\Internal\TenantLifecycleServiceProvider;
use ReflectionProperty;
use Tests\TestCase;

class ModuleProviderOrganizationTest extends TestCase
{
    public function test_all_enabled_module_owners_run_the_shared_lifecycle(): void
    {
        $registry = app(ModuleRegistry::class);
        $enabled = (new ManifestLoader(base_path('Modules')))->enabled(base_path('modules_statuses.json'), $registry);
        self::assertCount(21, $registry->all());

        foreach ($enabled as $key) {
            $name = $registry->get($key)->moduleName;
            $class = 'Modules\\' . $name . '\\Providers\\' . $name . 'ServiceProvider';
            self::assertInstanceOf(ModuleServiceProvider::class, $this->app->getProvider($class));
        }
        $paths = app('migrator')->paths();
        self::assertSame($paths, array_values(array_unique($paths)));
    }

    public function test_shared_provider_only_registers_fallback_migrations_when_vendor_discovery_is_disabled(): void
    {
        foreach ([true, false] as $discovery) {
            config(['modules.auto-discover.migrations' => $discovery]);
            $provider = new class($this->app) extends ModuleServiceProvider
            {
                protected string $moduleKey = 'base';

                protected bool $moduleDefaultViews = false;

                protected bool $moduleDefaultTranslations = false;

                protected bool $moduleDefaultRoutes = false;

                public array $registeredMigrations = [];

                protected function loadMigrationsFrom(mixed $paths): void
                {
                    $this->registeredMigrations[] = $paths;
                }
            };
            $provider->register();
            $provider->boot();
            self::assertSame($discovery ? [] : [module_path('Base', 'database/migrations')], $provider->registeredMigrations);
        }
    }

    public function test_repository_documentation_keeps_its_existing_path_without_database_migration_registration(): void
    {
        self::assertSame('repository', config('larecipe.sets.docs.source.driver'));
        self::assertSame(resource_path('docs'), config('larecipe.sets.docs.source.path'));
        self::assertFileExists(resource_path('docs/1.0/navigation.json'));

        foreach (app('migrator')->paths() as $path) {
            self::assertStringNotContainsString('/vendor/larecipe/larecipe/database/migrations', $path);
        }
    }

    public function test_exception_context_is_safe_before_facades_initialize_and_retains_diagnostic_identifiers(): void
    {
        $handler = app(ExceptionHandler::class);
        $callbacks = (new ReflectionProperty($handler, 'contextCallbacks'))->getValue($handler);
        self::assertNotEmpty($callbacks);
        $context = app(Repository::class);
        $context->add('request_id', 'bootstrap-request-fixture');
        $context->add('correlation_id', 'bootstrap-correlation-fixture');
        $context->add('job_id', 'bootstrap-job-fixture');
        $callback = $callbacks[0];
        self::assertSame('bootstrap-request-fixture', $callback()['request_id']);
        self::assertSame('bootstrap-correlation-fixture', $callback()['correlation_id']);
        self::assertSame('bootstrap-job-fixture', $callback()['job_id']);
        $application = Facade::getFacadeApplication();

        try {
            Facade::setFacadeApplication(null);
            self::assertSame([], $callback());
        } finally {
            Facade::setFacadeApplication($application);
            $context->forget(['request_id', 'correlation_id', 'job_id']);
        }
    }

    public function test_only_each_module_primary_provider_is_directly_in_providers_directory(): void
    {
        foreach (app(ModuleRegistry::class)->all() as $definition) {
            $module = $definition->moduleName;
            $directory = module_path($module, 'app/Providers');
            $actual = array_map('basename', glob($directory . '/*ServiceProvider.php') ?: []);
            self::assertSame([$module . 'ServiceProvider.php'], $actual, $directory);
        }
    }

    public function test_specialized_providers_remain_autoloadable_and_registerable(): void
    {
        self::assertTrue(is_subclass_of(CommsSettingsServiceProvider::class, ServiceProvider::class));
        self::assertTrue(is_subclass_of(TenantLifecycleServiceProvider::class, ServiceProvider::class));
    }
}
