<?php

declare(strict_types=1);

namespace Modules\Filament\Console;

use Filament\Actions\Commands\FileGenerators\ExporterClassGenerator;
use Filament\Support\Commands\Concerns\CanIndentStrings;
use Filament\Support\Commands\Concerns\CanManipulateFiles;
use Filament\Support\Commands\Concerns\CanReadModelSchemas;
use Illuminate\Console\Command;
use Symfony\Component\Console\Attribute\AsCommand;

use function Filament\Support\get_model_label;
use function Laravel\Prompts\text;

#[AsCommand(name: 'make:custom-filament-exporter')]
class MakeExporterCommand extends Command
{
    use CanIndentStrings;
    use CanManipulateFiles;
    use CanReadModelSchemas;

    protected $description = 'Create a new Filament exporter class with custom namespace support';

    protected $signature = 'make:custom-filament-exporter {name?} {--namespace=} {--G|generate} {--F|force}';

    public function handle(): int
    {
        // Retrieve and format the model name
        $model = (string) str($this->argument('name') ?? text(label: 'What is the model name?', placeholder: 'BlogPost', required: true))->studly()
            ->beforeLast('Exporter')->trim('/')->trim('\\')->trim(' ')->replace('/', '\\');

        if (blank($model)) {
            $model = 'Exporter';
        }
        $modelClass = (string) str($model)->afterLast('\\');
        $modelNamespace = $this->option('namespace') ? rtrim($this->option('namespace'), '\\') : (str($model)->contains('\\') ? (string) str($model)->beforeLast('\\') : '');
        // Check if the model is part of a module
        $isModule = str_contains($modelNamespace, 'Modules');

        // Set namespace and path based on whether it's in a module
        if ($isModule) {
            $baseNamespace = str_replace('\Models', '', $modelNamespace) . '\Filament\Exports';
            $modulePath = str_replace('\\', '/', str_replace('\Models', '', $modelNamespace));
            $basePath = base_path($modulePath . '/app/Filament/Exports/');
        } else {
            $baseNamespace = 'App\Filament\Exports';
            $basePath = app_path('Filament/Exports/');
        }
        $exporterClass = "{$modelClass}Exporter";
        $exporterPath = "{$basePath}{$exporterClass}.php";
        // Determine the fully qualified class name (FQCN) for the model
        $modelFqcn = $modelNamespace ? "{$modelNamespace}\\{$modelClass}" : "App\\Models\\{$modelClass}";

        // Prevent overwriting existing files unless forced
        if (! $this->option('force') && $this->checkForCollision([$exporterPath])) {
            return self::INVALID;
        }
        // Generate the exporter class file using the stub template
        $this->copyStubToApp('Exporter', $exporterPath, [
            'columns' => $this->indentString($this->option('generate') ? $this->getExporterColumns($modelFqcn, "{$baseNamespace}\\{$exporterClass}") : '//', 3),
            'model' => $modelFqcn,
            'modelClass' => $modelClass,
            'modelFqcn' => $modelFqcn,
            'modelLabel' => get_model_label($model),
            'namespace' => $baseNamespace,
            'exporterClass' => $exporterClass,
        ]);
        $this->components->info("Filament exporter [{$exporterPath}] created successfully.");

        return self::SUCCESS;
    }

    /**
     * Main command handler to create a new Filament exporter class.
     */
    protected function getDefaultStubPath(): string
    {
        return module_path('Filament', 'resources/stubs');
    }

    protected function getExporterColumns(string $modelFqcn, string $exporterFqcn): string
    {
        $generator = new ExporterClassGenerator($exporterFqcn, $modelFqcn, true);
        $generator->getFile();

        return $generator->outputExporterColumns();
    }
}
