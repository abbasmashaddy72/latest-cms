<?php

declare(strict_types=1);

namespace Modules\Developer\Console\Tooling\Parts;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use ReflectionClass;
use ReflectionMethod;

class AddRelationReturnTypesFromJson extends Command
{
    protected $signature = 'models:add-relation-return-types-from-json';

    protected $description = 'Add return type hints to relation methods in models based on JSON file';

    protected $relationNamespace = 'Illuminate\Database\Eloquent\Relations';

    /**
     * Main command handler. Loads relations from JSON, processes each model, and adds return types.
     */
    public function handle()
    {
        $this->info('Adding return types to relation methods from JSON...');
        $filePath = storage_path('generated/reports/model_relations.json');

        if (! File::exists($filePath)) {
            $this->error("JSON file does not exist: {$filePath}");

            return;
        }
        $relations = json_decode(File::get($filePath), true);

        foreach ($relations as $class => $methods) {
            $this->processClass($class, $methods);
        }
        $this->info('Return types added to all models from JSON.');
    }

    /**
     * Processes each class file and adds return types to specified relation methods.
     */
    protected function processClass($class, $methods)
    {
        $reflection = new ReflectionClass($class);
        $filePath = $reflection->getFileName();

        if (! File::exists($filePath)) {
            $this->error("File does not exist for class: {$class}");

            return;
        }
        $content = File::get($filePath);
        $modified = false;

        foreach ($methods as $methodName => $methodData) {
            if ($methodData['return_type']) {
                continue;
            }
            $method = $reflection->getMethod($methodName);
            $relationType = $methodData['relation'];
            $content = $this->addReturnType($content, $method, $relationType);
            $modified = true;
        }

        if ($modified) {
            $content = $this->sortUseStatements($content);
            File::put($filePath, $content);
            $this->info("Updated file: {$filePath}");
        } else {
            $this->info("No modifications needed for file: {$filePath}");
        }
    }

    /**
     * Adds the specified return type to a relation method if not already present.
     */
    protected function addReturnType($content, ReflectionMethod $method, $relationType)
    {
        $pattern = '/(public function ' . $method->getName() . '\s*\(\s*\))(?!\s*:\s*' . preg_quote($relationType, '/') . ')/';
        $replacement = '$1: ' . $relationType;
        $content = preg_replace($pattern, $replacement, $content);

        // Add the relation type to the use statements if not already imported
        if (! Str::contains($content, 'use ' . $this->relationNamespace . '\\' . $relationType . ';')) {
            $content = preg_replace('/(namespace.*?;)/', '$1' . "\n\nuse " . $this->relationNamespace . '\\' . $relationType . ';', $content, 1);
        }

        return $content;
    }

    /**
     * Sorts use statements alphabetically for cleaner code organization.
     */
    protected function sortUseStatements($content)
    {
        preg_match('/namespace.*?;/', $content, $namespaceMatch);
        preg_match('/use.*?;/s', $content, $useMatch);

        if (! $useMatch) {
            return $content;
        }
        $useStatements = explode(';', $useMatch[0]);
        array_pop($useStatements);
        sort($useStatements);
        $sortedUseStatements = implode(";\n", $useStatements) . ';';

        return str_replace($useMatch[0], $sortedUseStatements, $content);
    }
}
