<?php

declare(strict_types=1);

namespace Modules\Developer\Console\Tooling;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ListModels extends Command
{
    protected $signature = 'list:models';

    protected $description = 'List all models from Modules and base directories';

    /**
     * Handle the command to list models in both base and module directories.
     */
    public function handle()
    {
        $baseModels = $this->getModels(app_path('Models'));
        $moduleModels = $this->getModuleModels(base_path('Modules'));
        $this->info('Base Models:');

        foreach ($baseModels as $model) {
            $this->line($model);
        }
        $this->info('Module Models:');

        foreach ($moduleModels as $module => $models) {
            $this->info("Module: {$module}");

            foreach ($models as $model) {
                $this->line($model);
            }
        }

        return 0;
    }

    /**
     * Retrieve all model class names from a specified path.
     */
    protected function getModels($path)
    {
        $models = [];

        if (! File::exists($path)) {
            return $models;
        }

        foreach (File::allFiles($path) as $file) {
            $namespace = $this->getNamespace($file);
            $classname = $namespace . '\\' . $file->getFilenameWithoutExtension();

            if (class_exists($classname)) {
                $models[] = $classname;
            }
        }

        return $models;
    }

    /**
     * Retrieve all model class names organized by module.
     */
    protected function getModuleModels($path)
    {
        $modules = [];

        if (! File::exists($path)) {
            return $modules;
        }

        foreach (File::directories($path) as $directory) {
            $moduleName = basename($directory);
            $moduleModelPath = $directory . '/app/Models';
            $models = $this->getModels($moduleModelPath);

            if ((bool) ($models ?? null)) {
                $modules[$moduleName] = $models;
            }
        }

        return $modules;
    }

    /**
     * Get the namespace of a given file by reading its content.
     */
    protected function getNamespace($file)
    {
        $contents = File::get($file->getPathname());

        if (preg_match('/namespace\s+(.+?);/', $contents, $matches)) {
            return $matches[1];
        }

        return null;
    }
}
