<?php

declare(strict_types=1);

namespace Modules\Developer\Tests\Unit;

use DirectoryIterator;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Namespace_;
use PhpParser\Node\Stmt\Return_;
use PhpParser\ParserFactory;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

class GlobalCodeStructureStandardsTest extends TestCase
{
    private const LIFECYCLE_ORDER = [
        '__construct',
        'casts',
        'getCustomColumns',
        'boot',
        'booted',
        'performCreating',
        'performUpdating',
        'performSaving',
        'performDeleting',
        'performRestoring',
        'performAfterCreate',
        'performAfterUpdate',
        'performAfterSave',
        'performAfterDelete',
        'performAfterRestore',
        'relatedModelsForSoftDelete',
    ];

    private const RELATION_BUILDERS = [
        'hasOne',
        'belongsTo',
        'hasMany',
        'hasOneThrough',
        'hasManyThrough',
        'belongsToMany',
        'morphTo',
        'morphOne',
        'morphMany',
        'morphToMany',
        'morphedByMany',
    ];

    public function test_model_lifecycle_configuration_is_ordered_before_other_methods(): void
    {
        $checked = 0;

        foreach ($this->modelFiles() as $file) {
            foreach ($this->classesIn($file) as $class) {
                $names = array_map(
                    static fn (ClassMethod $method): string => $method->name->toString(),
                    array_values(array_filter($class->stmts, static fn ($stmt): bool => $stmt instanceof ClassMethod)),
                );
                $declared = array_values(array_filter($names, static fn (string $name): bool => in_array($name, self::LIFECYCLE_ORDER, true)));
                $expected = array_values(array_filter(self::LIFECYCLE_ORDER, static fn (string $name): bool => in_array($name, $declared, true)));
                self::assertSame($expected, array_slice($names, 0, count($declared)), $file->getPathname());
                $checked++;
            }
        }
        self::assertGreaterThan(0, $checked);
    }

    public function test_direct_model_relationship_builders_have_return_types(): void
    {
        $checked = 0;

        foreach ($this->modelFiles() as $file) {
            foreach ($this->classesIn($file) as $class) {
                foreach ($class->getMethods() as $method) {
                    foreach ($method->stmts ?? [] as $stmt) {
                        if (! $stmt instanceof Return_ || ! $stmt->expr instanceof MethodCall) {
                            continue;
                        }
                        $call = $stmt->expr;

                        if (! $call->var instanceof Variable || $call->var->name !== 'this'
                            || ! $call->name instanceof Identifier
                            || ! in_array($call->name->toString(), self::RELATION_BUILDERS, true)) {
                            continue;
                        }
                        self::assertNotNull($method->returnType, $file->getPathname() . '::' . $method->name->toString());
                        $checked++;
                    }
                }
            }
        }
        self::assertGreaterThan(0, $checked);
    }

    public function test_migrations_do_not_use_redundant_timestamp_or_manual_soft_delete_pairs(): void
    {
        $checked = 0;
        $manualTimestamps = <<<'REGEX'
/\$table->timestamp\('created_at',\s*0\)->nullable\(\);\s*\$table->timestamp\('updated_at',\s*0\)->nullable\(\);/
REGEX;
        $manualSoftDelete = <<<'REGEX'
/\$table->(?:timestamp|dateTime)\(['"]deleted_at['"]/
REGEX;

        foreach ($this->moduleFiles('database/migrations') as $file) {
            $source = file_get_contents($file->getPathname());
            self::assertDoesNotMatchRegularExpression($manualTimestamps, $source, $file->getPathname());
            self::assertDoesNotMatchRegularExpression($manualSoftDelete, $source, $file->getPathname());
            $checked++;
        }
        self::assertGreaterThan(0, $checked);
    }

    public function test_model_factories_are_not_reintroduced(): void
    {
        foreach ($this->modelFiles() as $file) {
            self::assertDoesNotMatchRegularExpression(
                '/\\buse\\s+HasFactory\\s*;|\\bfunction\\s+newFactory\\s*\\(/',
                file_get_contents($file->getPathname()),
                $file->getPathname(),
            );
        }
    }

    /** @return iterable<SplFileInfo> */
    private function modelFiles(): iterable
    {
        foreach ($this->moduleFiles('app/Models') as $file) {
            if (! str_contains($file->getPathname(), '/Models/Concerns/')) {
                yield $file;
            }
        }
    }

    /** @return iterable<SplFileInfo> */
    private function moduleFiles(string $directoryName): iterable
    {
        $modules = dirname(__DIR__, 4) . '/Modules';

        foreach (new DirectoryIterator($modules) as $module) {
            if ($module->isDot() || ! $module->isDir()) {
                continue;
            }
            $directory = $module->getPathname() . '/' . $directoryName;

            if (! is_dir($directory)) {
                continue;
            }

            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory)) as $file) {
                if ($file->isFile() && $file->getExtension() === 'php') {
                    yield $file;
                }
            }
        }
    }

    /** @return iterable<Class_> */
    private function classesIn(SplFileInfo $file): iterable
    {
        $parser = (new ParserFactory)->createForNewestSupportedVersion();
        $nodes = $parser->parse(file_get_contents($file->getPathname())) ?? [];

        foreach ($nodes as $node) {
            foreach ($node instanceof Namespace_ ? $node->stmts : [$node] as $statement) {
                if ($statement instanceof Class_) {
                    yield $statement;
                }
            }
        }
    }
}
