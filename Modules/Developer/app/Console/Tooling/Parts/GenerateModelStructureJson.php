<?php

declare(strict_types=1);

namespace Modules\Developer\Console\Tooling\Parts;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use PhpParser\Error;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Namespace_;
use PhpParser\Node\Stmt\Property;
use PhpParser\Node\Stmt\Return_;
use PhpParser\Node\Stmt\TraitUse;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;

class GenerateModelStructureJson extends Command
{
    protected $signature = 'models:generate-structure-json';

    protected $description = 'Generate JSON file with the structure of model files';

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
     * Main command handler. Scans specified directories and generates model structure JSON.
     */
    public function handle()
    {
        $directories = [
            app_path('Models'),
            base_path('Modules/*/app/Models'),
        ];
        $modelsData = [];

        foreach ($directories as $directoryPattern) {
            $directories = glob($directoryPattern, GLOB_ONLYDIR);

            foreach ($directories as $directory) {
                $this->scanDirectory($directory, $modelsData);
            }
        }
        $filePath = storage_path('generated/reports/model_structure.json');
        File::ensureDirectoryExists(dirname($filePath));
        File::put($filePath, json_encode($modelsData, JSON_PRETTY_PRINT));
        $this->info("Model structure JSON generated at: {$filePath}");
    }

    /**
     * Scans a directory for PHP model files and processes each.
     */
    protected function scanDirectory($directory, &$modelsData)
    {
        if (! File::exists($directory)) {
            $this->error("Directory does not exist: {$directory}");

            return;
        }
        $files = File::allFiles($directory);

        foreach ($files as $file) {
            if ($file->getExtension() === 'php') {
                $this->processFile($file, $modelsData);
            }
        }
    }

    /**
     * Processes a model file to extract and structure its traits, properties, methods, and relationships.
     */
    protected function processFile($file, &$modelsData)
    {
        $filePath = $file->getRealPath();
        $fileContent = file($filePath);
        $parser = (new ParserFactory)->createForHostVersion();
        $nodeFinder = new NodeFinder;

        try {
            $stmts = $parser->parse(file_get_contents($filePath));

            if (! $stmts) {
                $this->error('No statements found in file: ' . $filePath);

                return;
            }
            $namespaceNode = $nodeFinder->findFirstInstanceOf($stmts, Namespace_::class);
            $namespace = $namespaceNode ? $namespaceNode->name->toString() : null;
            $classNode = $nodeFinder->findFirstInstanceOf($stmts, Class_::class);

            if (! $classNode) {
                $this->error('No class found in file: ' . $filePath);

                return;
            }
            $className = $classNode->name->name;
            $uses = $this->extractUses($fileContent);
            $traits = $this->getTraits($classNode);
            $properties = $this->getProperties($classNode);
            $methods = $this->getMethods($classNode);
            $modelsData["{$namespace}\\{$className}"] = [
                'namespace' => $namespace,
                'uses' => $uses,
                'extends' => $classNode->extends ? $classNode->extends->toString() : null,
                'implements' => $classNode->implements ? array_map(fn ($impl) => $impl->toString(), $classNode->implements) : [],
                'traits' => $traits,
                'properties' => $properties,
                'methods' => $methods,
            ];
        } catch (Error $e) {
            $this->error('Parse error in file: ' . $filePath);
        }
    }

    /**
     * Extracts 'use' statements before the class declaration.
     */
    protected function extractUses($fileContent)
    {
        $uses = [];

        foreach ($fileContent as $line) {
            $trimmedLine = trim($line);

            if (strpos($trimmedLine, 'class ') === 0 || strpos($trimmedLine, 'abstract class ') === 0 || strpos($trimmedLine, 'interface ') === 0) {
                break;
            }

            if (strpos($trimmedLine, 'use ') === 0 && strpos($trimmedLine, ';') !== false) {
                $uses[] = trim(str_replace([
                    'use',
                    ';',
                ], '', $trimmedLine));
            }
        }

        return $uses;
    }

    /**
     * Retrieves traits used by the class.
     */
    protected function getTraits(Class_ $classNode)
    {
        $traits = [];

        foreach ($classNode->stmts as $stmt) {
            if ($stmt instanceof TraitUse) {
                foreach ($stmt->traits as $trait) {
                    $traits[] = $trait->toString();
                }
            }
        }

        return $traits;
    }

    /**
     * Retrieves properties in the class with visibility details.
     */
    protected function getProperties(Class_ $classNode)
    {
        $properties = [];

        foreach ($classNode->stmts as $stmt) {
            if (! $stmt instanceof Property) {
                continue;
            }

            foreach ($stmt->props as $prop) {
                $properties[] = [
                    'name' => $prop->name->toString(),
                    'visibility' => $this->getVisibility($stmt),
                    'start_line' => $stmt->getStartLine(),
                    'end_line' => $stmt->getEndLine(),
                ];
            }
        }

        return $properties;
    }

    /**
     * Retrieves methods in the class, including relationship type information.
     */
    protected function getMethods(Class_ $classNode)
    {
        $methods = [];

        foreach ($classNode->stmts as $stmt) {
            if (! $stmt instanceof ClassMethod) {
                continue;
            }
            $methodName = $stmt->name->toString();
            $relationshipType = $this->getRelationshipType($stmt);
            $methods[] = [
                'name' => $methodName,
                'start_line' => $stmt->getStartLine(),
                'end_line' => $stmt->getEndLine(),
                'is_relationship' => $relationshipType !== null,
                'relationship_type' => $relationshipType,
            ];
        }

        return $methods;
    }

    /**
     * Determines if a method is a relationship type by inspecting return type or body.
     */
    protected function getRelationshipType(ClassMethod $methodNode)
    {
        if ($methodNode->getReturnType() && $methodNode->getReturnType() instanceof Name) {
            $returnType = $methodNode->getReturnType()->toString();

            foreach ($this->relationMethods as $relationType) {
                if (stripos($returnType, $relationType) !== false) {
                    return $relationType;
                }
            }
        }

        foreach ($methodNode->stmts as $stmt) {
            if (! ($stmt instanceof Return_ && $stmt->expr instanceof MethodCall)) {
                continue;
            }
            $methodCallName = $stmt->expr->name->toString();

            if (array_key_exists($methodCallName, $this->relationMethods)) {
                return $this->relationMethods[$methodCallName];
            }
        }

        return null;
    }

    /**
     * Determines the visibility of a property or method.
     */
    protected function getVisibility($stmt)
    {
        if ($stmt->isPublic()) {
            return 'public';
        }

        if ($stmt->isProtected()) {
            return 'protected';
        }

        if ($stmt->isPrivate()) {
            return 'private';
        }

        return 'unknown';
    }
}
