<?php

declare(strict_types=1);

namespace Modules\Developer\Developer;

use PhpParser\Node;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;

class MigrationRelationships
{
    public function blocks(string $source, string $path): array
    {
        $nodes = (new ParserFactory)->createForNewestSupportedVersion()->parse($source) ?? [];
        $blocks = [];

        foreach ((new NodeFinder)->findInstanceOf($nodes, StaticCall::class) as $call) {
            if (! $call->class instanceof Name || $call->class->getLast() !== 'Schema' || ! $call->name instanceof Identifier || ! in_array($call->name->toString(), ['create', 'table'], true)) {
                continue;
            }
            $table = $this->tableName($call->args[0]->value ?? null);

            $closure = $call->args[1]->value ?? null;

            if (! $closure instanceof Closure) {
                continue;
            }
            // Unresolved dynamic names must never borrow another migration's constraints.
            $key = $table ?? $path . ':' . $call->getStartLine();
            $blocks[] = [
                'table' => $key,
                'manual' => $this->manual($closure->stmts),
                'constraints' => $this->constraints($closure->stmts),
            ];
        }

        return $blocks ? $blocks : [[
            'table' => $path,
            'manual' => $this->manual($nodes),
            'constraints' => $this->constraints($nodes),
        ]];
    }

    public function tableName(?Node $table): ?string
    {
        if ($table instanceof StaticCall && $table->class instanceof Name
            && $table->class->getLast() === 'ModuleTable'
            && $table->name instanceof Identifier && $table->name->toString() === 'name') {
            $table = $table->args[0]->value ?? null;
        }

        return $table instanceof String_ ? $table->value : null;
    }

    public function index(array $blocks, string $scope, array $index = []): array
    {
        foreach ($scope === 'both' ? ['central', 'tenant'] : [$scope] as $context) {
            foreach ($blocks as $block) {
                $index[$context][$block['table']] = array_replace($index[$context][$block['table']] ?? [], $block['constraints']);
            }
        }

        return $index;
    }

    public function constrained(string $column, string $table, string $scope, array $index): bool
    {
        foreach ($scope === 'both' ? ['central', 'tenant'] : [$scope] as $context) {
            if (! isset($index[$context][$table][$column])) {
                return false;
            }
        }

        return true;
    }

    private function manual(array $nodes): array
    {
        $columns = [];

        foreach ((new NodeFinder)->findInstanceOf($nodes, MethodCall::class) as $call) {
            $column = $call->args[0]->value ?? null;

            if ($call->name instanceof Identifier && in_array($call->name->toString(), ['unsignedInteger', 'unsignedBigInteger'], true) && $column instanceof String_ && str_ends_with($column->value, '_id')) {
                $columns[] = $column->value;
            }
        }

        return array_values(array_unique($columns));
    }

    private function constraints(array $nodes): array
    {
        $columns = [];

        foreach ((new NodeFinder)->findInstanceOf($nodes, MethodCall::class) as $call) {
            if (! $call->name instanceof Identifier || ! in_array($call->name->toString(), ['on', 'constrained'], true)) {
                continue;
            }
            $typed = $call->name->toString() === 'constrained';
            $references = false;
            $inner = $call->var;

            while ($inner instanceof MethodCall) {
                $name = $inner->name instanceof Identifier ? $inner->name->toString() : '';
                $references = $references || $name === 'references';

                if ($typed && in_array($name, ['foreignId', 'foreignUuid', 'foreignUlid'], true) || ! $typed && $references && $name === 'foreign') {
                    $argument = $inner->args[0]->value ?? null;
                    $values = $argument instanceof Array_ ? array_map(fn ($item) => $item->value, $argument->items) : [$argument];

                    foreach ($values as $value) {
                        if ($value instanceof String_) {
                            $columns[$value->value] = true;
                        }
                    }
                }
                $inner = $inner->var;
            }
        }

        return $columns;
    }
}
