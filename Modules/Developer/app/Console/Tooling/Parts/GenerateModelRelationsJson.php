<?php

declare(strict_types=1);

namespace Modules\Developer\Console\Tooling\Parts;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use ReflectionClass;
use ReflectionMethod;

class GenerateModelRelationsJson extends Command
{
    protected $signature = 'models:generate-relations-json';

    protected $description = 'Generate JSON file with model relations';

    protected $relationMethods = [
        'hasOne' => 'HasOne',
        'belongsTo' => 'BelongsTo',
        'hasMany' => 'HasMany',
        'hasOneThrough' => 'HasOneThrough',
        'hasManyThrough' => 'HasManyThrough',
        'belongsToMany' => 'BelongsToMany',
        'morphTo' => 'MorphTo',
        'morphOne' => 'MorphOne',
        'morphMany' => 'MorphMany',
        'morphToMany' => 'MorphToMany',
        'morphedByMany' => 'MorphedByMany',
    ];

    /**
     * Main command handler. Scans directories and generates a JSON file for model relations.
     */
    public function handle()
    {
        $directories = [
            app_path('Models'),
            base_path('Modules'),
        ];
        $relations = [];

        foreach ($directories as $directory) {
            $this->scanDirectory($directory, $relations);
        }
        $filePath = storage_path('generated/reports/model_relations.json');
        File::ensureDirectoryExists(dirname($filePath));
        File::put($filePath, json_encode($relations, JSON_PRETTY_PRINT));
        $this->info("Model relations JSON generated at: {$filePath}");
    }

    /**
     * Scans a directory for model files and processes each for relation methods.
     */
    protected function scanDirectory($directory, &$relations)
    {
        if (! File::exists($directory)) {
            $this->error("Directory does not exist: {$directory}");

            return;
        }
        $files = File::allFiles($directory);

        foreach ($files as $file) {
            if ($file->getExtension() === 'php' && $this->isModelFile($file)) {
                $this->processFile($file, $relations);
            }
        }
    }

    /**
     * Determines if a file is a model file by checking its path.
     */
    protected function isModelFile($file)
    {
        $path = $file->getRealPath();

        return strpos($path, 'Models') !== false && strpos($path, 'Scopes') === false;
    }

    /**
     * Processes a file to identify relation methods and store relation metadata.
     */
    protected function processFile($file, &$relations)
    {
        $className = $this->getClassNameFromFile($file->getRealPath());

        if (! $className) {
            $this->error("Unable to resolve class name from file: {$file->getRealPath()}");

            return;
        }

        if (! class_exists($className)) {
            $this->error("Class does not exist: {$className}");

            return;
        }
        $reflection = new ReflectionClass($className);

        if (! $reflection->isSubclassOf('Illuminate\Database\Eloquent\Model')) {
            return;
        }
        $relations[$className] = [];

        foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if ($method->class !== $className) {
                continue;
            }

            if (! $this->isRelationMethod($method)) {
                continue;
            }
            $relationType = $this->getRelationType($method);
            $relations[$className][$method->getName()] = [
                'relation' => $relationType,
                'return_type' => $method->hasReturnType(),
            ];
        }
    }

    /**
     * Extracts and returns the full class name with namespace from a file path.
     */
    protected function getClassNameFromFile($filePath)
    {
        $namespace = null;
        $class = null;
        $tokens = token_get_all(file_get_contents($filePath));

        $tokenCount = count($tokens);

        for ($i = 0; $i < $tokenCount; $i++) {
            if ($tokens[$i][0] === T_NAMESPACE) {
                $namespace = $this->getNamespace($tokens, $i);
            }

            if ($tokens[$i][0] === T_CLASS && isset($tokens[$i + 2][1])) {
                $class = $tokens[$i + 2][1];

                break;
            }
        }

        return $namespace && $class ? $namespace . '\\' . $class : null;
    }

    /**
     * Extracts the namespace from an array of tokens starting at a specific index.
     */
    protected function getNamespace($tokens, $i)
    {
        $namespace = '';

        $tokenCount = count($tokens);

        for ($j = $i + 2; $j < $tokenCount; $j++) {
            if ($tokens[$j] === ';') {
                break;
            }
            $namespace .= $tokens[$j][1];
        }

        return trim($namespace);
    }

    /**
     * Checks if a method is a relation method by examining its content.
     */
    protected function isRelationMethod(ReflectionMethod $method)
    {
        $content = file($method->getFileName());
        $methodContent = implode('', array_slice($content, $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1));

        foreach (array_keys($this->relationMethods) as $relation) {
            if (preg_match('/\$this->' . $relation . '\s*\(/', $methodContent)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Returns the relation type by analyzing the method content.
     */
    protected function getRelationType(ReflectionMethod $method)
    {
        $content = file($method->getFileName());
        $methodContent = implode('', array_slice($content, $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1));

        foreach ($this->relationMethods as $relation => $type) {
            if (preg_match('/\$this->' . $relation . '\s*\(/', $methodContent)) {
                return $type;
            }
        }

        return null;
    }
}
