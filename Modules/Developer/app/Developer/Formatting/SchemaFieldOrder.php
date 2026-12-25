<?php

declare(strict_types=1);

namespace Modules\Developer\Developer\Formatting;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use PhpParser\Node;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Property;
use PhpParser\Node\Stmt\Return_;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;
use ReflectionClass;

class SchemaFieldOrder
{
    private ?array $tables = null;

    public function normalize(string $source, string $path): string
    {
        $parser = (new ParserFactory)->createForNewestSupportedVersion();
        $nodes = $parser->parse($source) ?? [];
        $traverser = new NodeTraverser;
        $traverser->addVisitor(new NameResolver(null, ['replaceNodes' => false]));
        $nodes = $traverser->traverse($nodes);

        foreach ((new NodeFinder)
            ->findInstanceOf($nodes, Class_::class) as $class) {
            if (! isset($class->namespacedName) || ! is_a($class->namespacedName->toString(), Model::class, true)) {
                continue;
            }
            $reflection = new ReflectionClass($class->namespacedName->toString());
            $table = $reflection->getDefaultProperties()['table'] ?? Str::snake(Str::pluralStudly($class->name->toString()));
            $columns = $this->tables()[$table] ?? [];

            foreach ($class->stmts as $index => $statement) {
                if (! $statement instanceof Property || count($statement->props) !== 1) {
                    continue;
                }
                $property = $statement->props[0];

                if ($property->name->toString() === 'fillable' && $property->default instanceof Array_) {
                    $items = $property->default->items;

                    if (! collect($items)->every(fn ($item): bool => $item->value instanceof String_ && ! $item->key)) {
                        continue;
                    }

                    /** @var array<Node\ArrayItem&object{value: String_}> $items */
                    if (! $columns && $reflection->isAbstract() && $items) {
                        $names = array_map(fn ($item): string => $item->value->value, $items);
                        $best = 0;

                        foreach ($this->tables() as $candidate) {
                            $matches = count(array_intersect($names, $candidate));

                            if ($matches > $best && $matches / count($names) >= 0.8) {
                                $columns = $candidate;
                                $best = $matches;
                            }
                        }
                    }

                    if (! $columns) {
                        continue;
                    }
                    $order = array_flip($columns);
                    usort($items, fn ($left, $right): int => ($order[$left->value->value] ?? PHP_INT_MAX) <=> ($order[$right->value->value] ?? PHP_INT_MAX));
                    $property->default->items = $items;
                }

                if ($property->name->toString() === 'casts' && $property->default instanceof Array_ && ! $class->getMethod('casts') && ! $reflection->isAbstract()) {
                    $class->stmts[$index] = new ClassMethod('casts', [
                        'flags' => Class_::MODIFIER_PROTECTED,
                        'returnType' => new Identifier('array'),
                        'stmts' => [new Return_($property->default)],
                    ], $statement->getAttributes());
                }
            }
        }

        return (new ProjectPrinter)
            ->prettyPrintFile($nodes) . "\n";
    }

    public function tables(): array
    {
        if ($this->tables !== null) {
            return $this->tables;
        }
        $this->tables = [];
        $parser = (new ParserFactory)->createForNewestSupportedVersion();
        $finder = new NodeFinder;
        $paths = [
            ...(glob(database_path('migrations/*.php')) ?: []),
            ...(glob(base_path('Modules/*/database/migrations/*.php')) ?: []),
            ...(glob(base_path('Modules/*/database/migrations/tenant/*.php')) ?: []),
        ];
        sort($paths);
        $types = [
            'id',
            'increments',
            'bigIncrements',
            'uuid',
            'foreignId',
            'foreignUuid',
            'string',
            'text',
            'mediumText',
            'longText',
            'boolean',
            'tinyInteger',
            'smallInteger',
            'integer',
            'bigInteger',
            'unsignedBigInteger',
            'unsignedInteger',
            'unsignedSmallInteger',
            'unsignedTinyInteger',
            'decimal',
            'double',
            'float',
            'json',
            'jsonb',
            'date',
            'dateTime',
            'timestamp',
            'time',
            'enum',
            'char',
            'binary',
            'ipAddress',
            'rememberToken',
        ];

        foreach ($paths as $path) {
            foreach ($finder->findInstanceOf($parser->parse(file_get_contents($path)) ?? [], StaticCall::class) as $create) {
                if ($create->name->toString() !== 'create' || ! ($create->args[0]->value ?? null) instanceof String_ || ! ($create->args[1]->value ?? null) instanceof Closure) {
                    continue;
                }
                $table = $create->args[0]->value->value;
                $columns = [];

                foreach ($finder->findInstanceOf($create->args[1]->value->stmts, MethodCall::class) as $call) {
                    if (! $call->name instanceof Identifier) {
                        continue;
                    }
                    $method = $call->name->toString();
                    $argument = $call->args[0]->value ?? null;

                    if (in_array($method, $types, true)) {
                        $columns[] = $argument instanceof String_ ? $argument->value : ($method === 'rememberToken' ? 'remember_token' : 'id');
                    } elseif (in_array($method, [
                        'timestamps',
                        'nullableTimestamps',
                        'timestampsTz',
                    ], true)) {
                        array_push($columns, 'created_at', 'updated_at');
                    } elseif (in_array($method, [
                        'softDeletes',
                        'softDeletesTz',
                    ], true)) {
                        $columns[] = $argument instanceof String_ ? $argument->value : 'deleted_at';
                    } elseif (str_contains(strtolower($method), 'morphs') && $argument instanceof String_) {
                        array_push($columns, $argument->value . '_type', $argument->value . '_id');
                    }
                }
                $this->tables[$table] = array_values(array_unique($columns));
            }
        }

        return $this->tables;
    }
}
