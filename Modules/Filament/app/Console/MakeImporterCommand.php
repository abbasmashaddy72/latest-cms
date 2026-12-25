<?php

declare(strict_types=1);

namespace Modules\Filament\Console;

use Filament\Actions\Commands\FileGenerators\ImporterClassGenerator;
use Filament\Support\Commands\Concerns\CanIndentStrings;
use Filament\Support\Commands\Concerns\CanManipulateFiles;
use Filament\Support\Commands\Concerns\CanReadModelSchemas;
use Illuminate\Console\Command;
use Symfony\Component\Console\Attribute\AsCommand;

use function Filament\Support\get_model_label;
use function Laravel\Prompts\text;

#[AsCommand(name: 'make:custom-filament-importer')]
class MakeImporterCommand extends Command
{
    use CanIndentStrings;
    use CanManipulateFiles;
    use CanReadModelSchemas;

    protected $description = 'Create a new Filament importer class with custom namespace support';

    protected $signature = 'make:custom-filament-importer {name?} {--namespace=} {--G|generate} {--F|force}';

    public function handle(): int
    {
        // Capture and format the model name input
        $model = (string) str($this->argument('name') ?? text(label: 'What is the model name?', placeholder: 'BlogPost', required: true))->studly()
            ->beforeLast('Importer')->trim('/')->trim('\\')->trim(' ')->studly()->replace('/', '\\');

        if (blank($model)) {
            $model = 'Importer';
        }
        $modelClass = (string) str($model)->afterLast('\\');
        $modelNamespace = $this->option('namespace') ? rtrim($this->option('namespace'), '\\') : (str($model)->contains('\\') ? (string) str($model)->beforeLast('\\') : '');
        // Check if the model is within a module and set paths accordingly
        $isModule = str_contains($modelNamespace, 'Modules');

        if ($isModule) {
            $baseNamespace = str_replace('\Models', '', $modelNamespace) . '\Filament\Imports';
            $modulePath = str_replace('\\', '/', str_replace('\Models', '', $modelNamespace));
            $basePath = base_path($modulePath . '/app/Filament/Imports/');
        } else {
            $baseNamespace = 'App\Filament\Imports';
            $basePath = app_path('Filament/Imports/');
        }
        $importerClass = "{$modelClass}Importer";
        $importerPath = "{$basePath}{$importerClass}.php";
        // Define the fully qualified model class name
        $modelFqcn = $modelNamespace ? "{$modelNamespace}\\{$modelClass}" : "App\\Models\\{$modelClass}";

        // Prevent overwriting existing files unless the force option is provided
        if (! $this->option('force') && $this->checkForCollision([$importerPath])) {
            return self::INVALID;
        }
        // Generate the Importer class file using the stub template
        $this->copyStubToApp('Importer', $importerPath, [
            'columns' => $this->indentString($this->option('generate') ? $this->getImporterColumns($modelFqcn, "{$baseNamespace}\\{$importerClass}") : '//', 3),
            'model' => $modelFqcn,
            'modelClass' => $modelClass,
            'modelFqcn' => $modelFqcn,
            'modelLabel' => get_model_label($model),
            'namespace' => $baseNamespace,
            'importerClass' => $importerClass,
        ]);
        $this->components->info("Filament importer [{$importerPath}] created successfully.");

        return self::SUCCESS;
    }

    /**
     * Handle the command to create a new custom importer class.
     */
    protected function getDefaultStubPath(): string
    {
        return module_path('Filament', 'resources/stubs');
    }

    protected function getImporterColumns(string $modelFqcn, string $importerFqcn): string
    {
        $generator = new ImporterClassGenerator($importerFqcn, $modelFqcn, 'create', null, true);
        $generator->getFile();

        return $generator->outputImporterColumns();
    }
}
