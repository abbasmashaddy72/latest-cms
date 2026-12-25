<?php

declare(strict_types=1);

namespace Modules\Developer\Console\Tooling\Parts;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class GenerateModifiedModelFromJson extends Command
{
    protected $signature = 'models:generate-modified-from-json {--replace : Delete original .php files and replace them with .bkp files}';

    protected $description = 'Generate modified model files with .bkp extension based on JSON structure, optionally replacing the original .php files';

    protected $methodsToAppend = [
        '__construct',
        'casts',
        'getCustomColumns',
        'boot',
        'performCreating',
        'performAfterCreate',
        'performUpdating',
        'performAfterUpdate',
        'performSaving',
        'performAfterSave',
        'performDeleting',
        'performAfterDelete',
        'performRestoring',
        'performAfterRestore',
        'relatedModelsForSoftDelete',
    ];

    protected $propertiesToHandle = [
        'policyClass',
        'policyForeignKey',
        'fillable',
        'translatable',
    ];

    protected $relationMethodsOrder = [
        'HasOne',
        'BelongsTo',
        'HasMany',
        'HasOneThrough',
        'HasManyThrough',
        'BelongsToMany',
        'MorphTo',
        'MorphOne',
        'MorphMany',
        'MorphToMany',
        'MorphedByMany',
    ];

    /**
     * Main command handler. Generates modified models and optionally replaces original files.
     */
    public function handle()
    {
        $jsonFilePath = storage_path('generated/reports/model_structure.json');

        if (! File::exists($jsonFilePath)) {
            $this->error("JSON file not found at {$jsonFilePath}");

            return;
        }
        $modelsData = json_decode(File::get($jsonFilePath), true);

        foreach ($modelsData as $modelName => $modelData) {
            $this->processModel($modelName, $modelData);
        }
        $this->info('Modified model files have been generated with .bkp extension.');

        if ($this->option('replace')) {
            $this->replaceOriginalFiles($modelsData);
            $this->info('Original model files have been replaced with the modified versions.');
        }
    }

    /**
     * Processes a model to generate a modified version with a .bkp extension.
     */
    protected function processModel($modelName, $modelData)
    {
        $classPath = str_replace('\\', DIRECTORY_SEPARATOR, $modelName);
        $filePath = $this->determineFilePath($classPath);

        if (! $filePath) {
            return;
        }
        $backupFilePath = $filePath . '.bkp';

        if (! File::exists($filePath)) {
            $this->error("Model file not found: {$filePath}");

            return;
        }
        $originalContent = file($filePath);
        $newContent = [];
        $this->appendNamespaceAndUses($newContent, $modelData, $modelName);
        $this->appendClassDefinition($newContent, $modelData, $modelName);
        $this->handlePropertiesAndMethods($newContent, $originalContent, $modelData);
        $newContent[] = "}\n";
        File::put($backupFilePath, implode('', $newContent));
    }

    /**
     * Appends the namespace and use statements to the new content.
     */
    protected function appendNamespaceAndUses(&$newContent, $modelData, $modelName)
    {
        $newContent[] = "<?php\n\ndeclare(strict_types=1);\n\n\n\n";
        $newContent[] = 'namespace ' . $modelData['namespace'] . ";\n\n";

        foreach ($modelData['uses'] as $use) {
            $newContent[] = 'use ' . $use . ";\n";
        }
        $newContent[] = "\n";
    }

    /**
     * Appends the class definition, traits, and properties to the new content.
     */
    protected function appendClassDefinition(&$newContent, $modelData, $modelName)
    {
        $newContent[] = 'class ' . class_basename($modelName) . ' extends ' . $modelData['extends'];

        if ((bool) ($modelData['implements'] ?? null)) {
            $newContent[] = ' implements ' . implode(', ', $modelData['implements']);
        }
        $newContent[] = "\n{\n";

        foreach ($modelData['traits'] as $trait) {
            $newContent[] = '    use ' . $trait . ";\n";
        }
        $newContent[] = "\n";
    }

    /**
     * Handles properties and methods, processing special properties and methods in order.
     */
    protected function handlePropertiesAndMethods(&$newContent, $originalContent, $modelData)
    {
        $fillableStart = $translatableStart = null;

        foreach ($this->propertiesToHandle as $propertyToHandle) {
            foreach ($modelData['properties'] as $property) {
                if ($property['name'] !== $propertyToHandle) {
                    continue;
                }

                if ($propertyToHandle === 'fillable') {
                    $fillableStart = $property;
                } elseif ($propertyToHandle === 'translatable') {
                    $translatableStart = $property;
                } else {
                    $newContent[] = $this->extractLines($originalContent, $property['start_line'], $property['end_line']);
                    $newContent[] = "\n";
                }
            }
        }

        foreach ($modelData['properties'] as $property) {
            if (! in_array($property['name'], $this->propertiesToHandle)) {
                $newContent[] = $this->extractLines($originalContent, $property['start_line'], $property['end_line']);
            }
        }

        if ($translatableStart) {
            $newContent[] = $this->extractLines($originalContent, $translatableStart['start_line'], $translatableStart['end_line']);
            $newContent[] = "\n";
        }

        if ($fillableStart) {
            $newContent[] = $this->extractLines($originalContent, $fillableStart['start_line'], $fillableStart['end_line']);
            $newContent[] = "\n";
        }

        foreach ($this->methodsToAppend as $methodName) {
            $this->appendMethodByName($modelData, $originalContent, $newContent, $methodName);
        }

        foreach ($this->relationMethodsOrder as $relationType) {
            foreach ($modelData['methods'] as $method) {
                if ($method['is_relationship'] && $method['relationship_type'] === $relationType) {
                    $newContent[] = $this->formatMethod($originalContent, $method);
                }
            }
        }
        $this->appendOtherMethods($newContent, $modelData, $originalContent);
    }

    /**
     * Appends other methods in alphabetical order to the new content.
     */
    protected function appendOtherMethods(&$newContent, $modelData, $originalContent)
    {
        $otherMethods = array_filter($modelData['methods'], function ($method) {
            return ! $method['is_relationship'] && ! in_array($method['name'], $this->methodsToAppend);
        });
        usort($otherMethods, fn ($a, $b) => strcmp($a['name'], $b['name']));

        foreach ($otherMethods as $method) {
            $newContent[] = $this->formatMethod($originalContent, $method);
        }
    }

    /**
     * Appends a specific method by its name to the new content.
     */
    protected function appendMethodByName($modelData, $originalContent, &$newContent, $methodName)
    {
        foreach ($modelData['methods'] as $method) {
            if ($method['name'] === $methodName) {
                $newContent[] = $this->extractLines($originalContent, $method['start_line'], $method['end_line']);
                $newContent[] = "\n";

                break;
            }
        }
    }

    /**
     * Formats a method from the original content for inclusion in the new content.
     */
    protected function formatMethod($originalContent, $method)
    {
        return implode('', array_slice($originalContent, $method['start_line'] - 1, $method['end_line'] - $method['start_line'] + 1)) . "\n";
    }

    /**
     * Extracts lines from a file content array based on start and end line numbers.
     */
    protected function extractLines($fileContent, $startLine, $endLine)
    {
        return implode('', array_slice($fileContent, $startLine - 1, $endLine - $startLine + 1));
    }

    /**
     * Determines the file path for a given class based on its namespace.
     */
    protected function determineFilePath($classPath)
    {
        if (str_starts_with($classPath, 'App' . DIRECTORY_SEPARATOR)) {
            return base_path('app' . substr($classPath, 3) . '.php');
        }

        if (str_starts_with($classPath, 'Modules' . DIRECTORY_SEPARATOR)) {
            return base_path(str_replace(DIRECTORY_SEPARATOR . 'Models', DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Models', $classPath) . '.php');
        }
        $this->error("Model file path not recognized: {$classPath}");

        return null;
    }

    /**
     * Replaces original files with the .bkp modified files if the replace option is set.
     */
    protected function replaceOriginalFiles($modelsData)
    {
        foreach ($modelsData as $modelName => $modelData) {
            $filePath = $this->determineFilePath(str_replace('\\', DIRECTORY_SEPARATOR, $modelName));

            if (! $filePath) {
                continue;
            }
            $backupFilePath = $filePath . '.bkp';

            if (File::exists($filePath) && File::exists($backupFilePath)) {
                File::delete($filePath);
                File::move($backupFilePath, $filePath);
            }
        }
    }
}
