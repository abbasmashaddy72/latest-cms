<?php

declare(strict_types=1);

namespace Modules\Filament\Console\Developer;

use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Modules\Base\Support\ModuleHelpers;
use ReflectionClass;

class GenerateModulePolicies extends Command
{
    protected $signature = 'generate:module-policies
        {--module=* : Generate policies only for the specified module names}
        {--ignore-existing : Skip policies that already exist}
        {--force : Overwrite policies that already exist}
        {--include-disabled : Include modules disabled in modules_statuses.json}';

    protected $description = 'Generate convention-based policies for Eloquent models in application modules';

    public function handle(): int
    {
        $modules = $this->modulesToProcess();

        if ($modules === []) {
            $this->warn('No matching modules were found.');

            return self::SUCCESS;
        }
        $generated = 0;
        $skipped = 0;

        foreach ($modules as $moduleName) {
            foreach ($this->discoverModuleModels($moduleName) as $modelClass) {
                if ($this->generatePolicy($moduleName, $modelClass)) {
                    $generated++;
                } else {
                    $skipped++;
                }
            }
        }
        $this->newLine();
        $this->info("Policy generation complete. Generated: {$generated}; skipped: {$skipped}.");
        $this->line('Register generated policies in the model-owning provider modelPolicies() method.');

        return self::SUCCESS;
    }

    /**
     * @return array<int, string>
     */
    private function modulesToProcess(): array
    {
        $requestedModules = collect($this->option('module'))
            ->filter()
            ->map(fn (string $module): string => trim($module))
            ->values();
        $modulesPath = config('modules.paths.modules', base_path('Modules'));
        $availableModules = collect(File::directories($modulesPath))->map(fn (string $path): string => basename($path));

        if (! $this->option('include-disabled')) {
            $activeModules = ModuleHelpers::getActiveModules();
            $availableModules = $availableModules->filter(fn (string $module): bool => in_array($module, $activeModules, true));
        }

        if ($requestedModules->isNotEmpty()) {
            $availableModules = $availableModules->filter(fn (string $module): bool => $requestedModules->contains(fn (string $requested): bool => strcasecmp($requested, $module) === 0));
        }

        return $availableModules->sort()->values()->all();
    }

    /**
     * @return array<int, class-string<Model>>
     */
    private function discoverModuleModels(string $moduleName): array
    {
        $modelDirectory = module_path($moduleName, 'app/Models');

        if (! File::isDirectory($modelDirectory)) {
            return [];
        }

        return collect(File::allFiles($modelDirectory))
            ->filter(fn ($file): bool => $file->getExtension() === 'php')
            ->map(function ($file) use ($moduleName, $modelDirectory): string {
                $relativePath = Str::beforeLast(str_replace(DIRECTORY_SEPARATOR, '\\', $file->getPathname()), '.php');
                $relativeModelsPath = Str::after($relativePath, str_replace(DIRECTORY_SEPARATOR, '\\', $modelDirectory) . '\\');

                return "Modules\\{$moduleName}\\Models\\{$relativeModelsPath}";
            })
            ->filter(function (string $modelClass): bool {
                if (in_array(class_basename($modelClass), config('developer_tools.policy_excluded_models', []), true)) {
                    return false;
                }

                if (! class_exists($modelClass) || ! is_subclass_of($modelClass, Model::class)) {
                    return false;
                }

                return ! (new ReflectionClass($modelClass))->isAbstract();
            })->sort()
            ->values()
            ->all();
    }

    private function generatePolicy(string $moduleName, string $modelClass): bool
    {
        [$policyClass, $policyNamespace, $policyPath] = $this->policyDetails($moduleName, $modelClass);

        if (File::exists($policyPath) && ! $this->option('force')) {
            if (! $this->option('ignore-existing')) {
                $this->line("Policy already exists for {$modelClass}: {$policyClass}");
            }

            return false;
        }
        $stub = $this->loadStub();

        if ($stub === null) {
            $this->error('Stub file not found at Modules/Filament/resources/stubs/policy.stub.');

            return false;
        }
        File::ensureDirectoryExists(dirname($policyPath));
        File::put($policyPath, $this->formatStub($stub, $modelClass, $policyNamespace, class_basename($policyClass)));
        $this->info("Generated {$policyClass} for {$modelClass}");

        return true;
    }

    /**
     * @return array{0: class-string, 1: string, 2: string}
     */
    private function policyDetails(string $moduleName, string $modelClass): array
    {
        $relativeModelClass = Str::after($modelClass, "Modules\\{$moduleName}\\Models\\");
        $policyRelativeClass = $relativeModelClass . 'Policy';
        $policyClass = "Modules\\{$moduleName}\\Policies\\{$policyRelativeClass}";
        $policyNamespace = Str::beforeLast($policyClass, '\\');
        $policyPath = module_path($moduleName, 'app/Policies/' . str_replace('\\', '/', $policyRelativeClass) . '.php');

        return [
            $policyClass,
            $policyNamespace,
            $policyPath,
        ];
    }

    private function loadStub(): ?string
    {
        $stubPath = module_path('Filament', 'resources/stubs/policy.stub');

        return File::exists($stubPath) ? File::get($stubPath) : null;
    }

    private function formatStub(string $stub, string $modelClass, string $policyNamespace, string $policyClass): string
    {
        $modelName = class_basename($modelClass);
        $modelCustomFormat = $this->convertModelNameToCustomFormat($modelName);

        return str_replace([
            '{{ namespace }}',
            '{{ auth_model_fqcn }}',
            '{{ model_fqcn }}',
            '{{ modelPolicy }}',
            '{{ auth_model_variable }}',
            '{{ auth_model_name }}',
            '{{ model_name }}',
            '{{ model_variable }}',
            '{{ ViewAny }}',
            '{{ View }}',
            '{{ Create }}',
            '{{ Update }}',
            '{{ Delete }}',
            '{{ DeleteAny }}',
            '{{ ForceDelete }}',
            '{{ ForceDeleteAny }}',
            '{{ Restore }}',
            '{{ RestoreAny }}',
            '{{ Replicate }}',
            '{{ Reorder }}',
        ], [
            $policyNamespace,
            'Illuminate\Contracts\Auth\Authenticatable',
            $modelClass,
            $policyClass,
            'user',
            'User',
            $modelName,
            Str::camel($modelName),
            "view_any_{$modelCustomFormat}",
            "view_{$modelCustomFormat}",
            "create_{$modelCustomFormat}",
            "update_{$modelCustomFormat}",
            "delete_{$modelCustomFormat}",
            "delete_any_{$modelCustomFormat}",
            "force_delete_{$modelCustomFormat}",
            "force_delete_any_{$modelCustomFormat}",
            "restore_{$modelCustomFormat}",
            "restore_any_{$modelCustomFormat}",
            "replicate_{$modelCustomFormat}",
            "reorder_{$modelCustomFormat}",
        ], $stub);
    }

    private function convertModelNameToCustomFormat(string $modelName): string
    {
        return Str::of($modelName)
            ->snake('::')
            ->lower()
            ->toString();
    }
}
