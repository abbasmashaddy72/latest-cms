<?php

declare(strict_types=1);

namespace Modules\Base\Modules;

use Illuminate\Foundation\Support\Providers\RouteServiceProvider;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;
use Nwidart\Modules\Traits\PathNamespace;

/**
 * Single lifecycle for nwidart-discovered Insure360 module providers.
 *
 * nwidart 13 registers migration and translation paths independently when
 * auto-discovery is enabled. Do not register either path a second time.
 * The tenant migration dispatcher retains ownership of tenant subdirectories.
 */
abstract class ModuleServiceProvider extends ServiceProvider
{
    use PathNamespace;

    protected ?string $moduleTranslationNamespace = null;

    protected ?string $moduleViewNamespace = null;

    protected string $moduleKey;

    /** @var list<class-string<ServiceProvider>> */
    protected array $moduleProviders = [];

    /** Modules with published or alternate namespaces keep their own registrations. */
    protected bool $moduleDefaultViews = true;

    protected bool $moduleDefaultTranslations = true;

    /** The CMS and Tenant modules have dedicated route registrars. */
    protected bool $moduleDefaultRoutes = true;

    /** Legacy providers may have a deliberately different config namespace. */
    protected bool $moduleDefaultConfig = true;

    private bool $active = false;

    final public function register(): void
    {
        $loader = new ManifestLoader(base_path('Modules'));
        if (! $this->app->bound(ModuleRegistry::class)) {
            $this->app->singleton(ModuleRegistry::class, fn (): ModuleRegistry => $loader->load());
        }
        $registry = $this->app->make(ModuleRegistry::class);
        $enabled = $loader->enabled((string) config('modules.activators.file.statuses-file', base_path('modules_statuses.json')), $registry);
        $module = $registry->get($this->moduleKey);
        $this->active = in_array($module->key, $enabled, true);

        if (! $this->active) {
            return;
        }

        $path = module_path($module->moduleName, 'config/config.php');

        if ($this->moduleDefaultConfig && is_file($path)) {
            $this->mergeConfigFrom($path, $module->key);
        }

        foreach ($this->moduleProviders as $provider) {
            if (is_subclass_of($provider, RouteServiceProvider::class)) {
                $this->moduleDefaultRoutes = false;
            }
            $this->app->register($provider);
        }

        $this->registerModule();
    }

    final public function boot(): void
    {
        if (! $this->active) {
            return;
        }

        $module = $this->app->make(ModuleRegistry::class)->get($this->moduleKey);
        $root = module_path($module->moduleName);

        if ($this->moduleDefaultRoutes) {
            foreach (['web', 'api'] as $route) {
                $file = $root . '/routes/' . $route . '.php';

                if (is_file($file)) {
                    $this->loadRoutesFrom($file);
                }
            }
        }

        if (
            ! config('modules.auto-discover.migrations', true)
            && is_dir($root . '/database/migrations')
        ) {
            $this->loadMigrationsFrom($root . '/database/migrations');
        }

        if ($this->moduleDefaultViews && is_dir($root . '/resources/views')) {
            $this->registerViews();
        }

        if (
            $this->moduleDefaultTranslations
            && (! config('modules.auto-discover.translations', false)
                || ($this->moduleTranslationNamespace ?? $module->key) !== strtolower($module->moduleName)
                || is_dir(resource_path('lang/modules/' . ($this->moduleTranslationNamespace ?? $module->key)))
                || is_dir(lang_path('modules/' . ($this->moduleTranslationNamespace ?? $module->key))))
            && is_dir($root . '/lang')
        ) {
            $this->registerTranslations();
        }

        $this->bootModule();
    }

    public function registerTranslations(): void
    {
        $module = $this->app->make(ModuleRegistry::class)->get($this->moduleKey);
        $namespace = $this->moduleTranslationNamespace ?? $module->key;
        $path = resource_path('lang/modules/' . $namespace);

        if (! is_dir($path)) {
            $path = lang_path('modules/' . $namespace);
        }

        if (! is_dir($path)) {
            $path = module_path($module->moduleName, 'lang');
        }
        $this->loadTranslationsFrom($path, $namespace);
        if (! config('modules.auto-discover.translations', false) || $path !== module_path($module->moduleName, 'lang')) {
            $this->loadJsonTranslationsFrom($path);
        }
    }

    public function registerViews(): void
    {
        $module = $this->app->make(ModuleRegistry::class)->get($this->moduleKey);
        $namespace = $this->moduleViewNamespace ?? $module->key;
        $source = module_path($module->moduleName, 'resources/views');
        $paths = [];

        foreach ((array) config('view.paths', []) as $path) {
            if (is_dir($path . '/modules/' . $namespace)) {
                $paths[] = $path . '/modules/' . $namespace;
            }
        }
        $this->publishes([$source => resource_path('views/modules/' . $namespace)], ['views', $namespace . '-module-views']);
        $this->loadViewsFrom([...$paths, $source], $namespace);
        Blade::componentNamespace($this->module_namespace($module->moduleName, $this->app_path(config('modules.paths.generator.component-class.path'))), $namespace);
    }

    protected function registerModule(): void {}

    protected function bootModule(): void {}
}
