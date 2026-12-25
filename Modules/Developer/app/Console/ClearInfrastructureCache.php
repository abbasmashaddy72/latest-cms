<?php

declare(strict_types=1);

namespace Modules\Developer\Console;

use Exception;
use FilesystemIterator;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;
use Modules\Base\Support\ModelHelpers;
use Modules\Base\Support\ModuleHelpers;
use Throwable;

class ClearInfrastructureCache extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'infrastructure:cache-clear
                           {--all : Clear all application caches}
                           {--modules : Clear all module helper caches}
                           {--models : Clear all model helper caches}
                           {--module= : Clear cache for a specific module}
                           {--model= : Clear cache for a specific model}
                           {--tags= : Clear cache with specific tags (comma separated)}
                           {--redis : Clear Redis cache}
                           {--file : Clear file cache}
                           {--application : Clear application cache (config, routes, views)}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Clear application caches with various selective options';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $options = $this->selectedOptions();

        if ($this->option('all')) {
            $this->clearAllCaches();

            return Command::SUCCESS;
        }

        if ($options['application']) {
            $this->clearApplicationCaches();
        }

        if ($options['modules']) {
            $this->clearModuleHelperCaches();
        }

        if ($options['models']) {
            $this->clearModelHelperCaches();
        }

        if ($options['module']) {
            $this->clearSpecificModule($options['module']);
        }

        if ($options['model']) {
            $this->clearSpecificModel($options['model']);
        }

        if ($options['tags']) {
            $this->clearTaggedCaches($options['tags']);
        }

        if ($options['redis']) {
            $this->clearRedisCache();
        }

        if ($options['file']) {
            $this->clearFileCache();
        }

        return Command::SUCCESS;
    }

    private function selectedOptions(): array
    {
        $options = [
            'modules' => $this->option('modules'),
            'models' => $this->option('models'),
            'module' => $this->option('module'),
            'model' => $this->option('model'),
            'tags' => $this->option('tags'),
            'redis' => $this->option('redis'),
            'file' => $this->option('file'),
            'application' => $this->option('application'),
        ];

        // With no flags, maintain the original behavior: clear helper caches only.
        if (! $this->option('all') && ! array_filter($options)) {
            $options['modules'] = true;
            $options['models'] = true;
        }

        return $options;
    }

    private function clearAllCaches(): void
    {
        $this->info('Clearing all application caches...');
        $this->call('config:clear');
        $this->call('route:clear');
        $this->call('view:clear');

        try {
            if (config('cache.default') === 'redis') {
                Redis::command('flushdb');
                $this->info('Redis cache cleared.');
            }
        } catch (Exception $exception) {
            $this->warn("Could not clear Redis: {$exception->getMessage()}");
        }

        Cache::flush();
        $this->info('All application caches cleared successfully!');
    }

    private function clearApplicationCaches(): void
    {
        $this->info('Clearing Laravel application caches...');
        $this->call('config:clear');
        $this->call('route:clear');
        $this->call('view:clear');
        $this->info('Application caches cleared successfully!');
    }

    private function clearModuleHelperCaches(): void
    {
        $this->info('Clearing module helper caches...');
        ModuleHelpers::clearCache();
        $this->info('Module helper caches cleared successfully!');
    }

    private function clearModelHelperCaches(): void
    {
        $this->info('Clearing model helper caches...');
        ModelHelpers::clearCache();
        $this->info('Model helper caches cleared successfully!');
    }

    private function clearSpecificModule(string $module): void
    {
        $this->info("Clearing cache for module: {$module}");
        ModuleHelpers::clearModuleCache($module);
        $this->info("Cache for module {$module} cleared successfully!");
    }

    private function clearSpecificModel(string $model): void
    {
        $modelClass = str_contains($model, '\\') ? $model : "App\\Models\\{$model}";
        $this->info("Clearing cache for model: {$modelClass}");
        ModelHelpers::clearModelCache($modelClass);
        $this->info("Cache for model {$modelClass} cleared successfully!");
    }

    private function clearTaggedCaches(string $tags): void
    {
        $tagArray = explode(',', $tags);
        $this->info('Clearing caches with tags: ' . implode(', ', $tagArray));

        try {
            foreach ($tagArray as $tag) {
                Cache::tags($tag)->flush();
            }
            $this->info('Tagged caches cleared successfully!');
        } catch (Exception $exception) {
            $this->error('Error clearing tagged caches: ' . $exception->getMessage());
            $this->warn('Note: Not all cache drivers support tags');
        }
    }

    private function clearRedisCache(): void
    {
        $this->info('Clearing Redis cache...');

        try {
            Redis::command('flushdb');
            $this->info('Redis cache cleared successfully!');
        } catch (Exception $exception) {
            $this->error('Error clearing Redis cache: ' . $exception->getMessage());
        }
    }

    private function clearFileCache(): void
    {
        $this->info('Clearing file cache...');
        $cacheDir = config('cache.stores.file.path');

        if (! is_dir($cacheDir)) {
            $this->warn('File cache directory not found!');

            return;
        }

        foreach (new FilesystemIterator($cacheDir) as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            try {
                if (! unlink($file->getPathname())) {
                    $this->warn('A file cache entry could not be removed.');
                }
            } catch (Throwable) {
                $this->warn('A file cache entry could not be removed.');
            }
        }
        $this->info('File cache cleared successfully!');
    }
}
