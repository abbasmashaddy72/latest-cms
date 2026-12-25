<?php

declare(strict_types=1);

namespace Modules\Base\Database;

use Illuminate\Database\Schema\Builder;
use Illuminate\Support\Facades\Schema;
use LogicException;
use PhpParser\Node;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;

/** Inspect pending create operations without executing a migration or inventing history. */
class MigrationPreflight
{
    public function assertCompatible(array $files, Builder $schema): void
    {
        $parser = (new ParserFactory)->createForNewestSupportedVersion();
        $finder = new NodeFinder;

        foreach ($files as $file) {
            $nodes = (new NodeTraverser(new NameResolver))->traverse($parser->parse(file_get_contents($file)) ?? []);

            foreach ($finder->findInstanceOf($nodes, ClassMethod::class) as $method) {
                if (strtolower($method->name->toString()) !== 'up') {
                    continue;
                }
                $variables = [];

                foreach ($finder->findInstanceOf($method->stmts ?? [], Assign::class) as $assignment) {
                    if ($assignment->var instanceof Variable && is_string($assignment->var->name)) {
                        $variables[$assignment->var->name] = $this->value($assignment->expr, $variables);
                    }
                }

                foreach ($finder->findInstanceOf($method->stmts ?? [], StaticCall::class) as $call) {
                    if (! $call->class instanceof Name || $call->class->toString() !== 'Illuminate\\Support\\Facades\\Schema' || ! $call->name instanceof Identifier || strtolower($call->name->toString()) !== 'create') {
                        continue;
                    }
                    $this->assertTableAvailable($this->value($call->args[0]->value ?? null, $variables), $schema, $file);
                }

                // Schema::connection('central')->create() is a method call on
                // the connection builder, not a Schema::create() static call.
                // Inspect it against its explicitly selected database rather
                // than the migrator's default connection.
                foreach ($finder->findInstanceOf($method->stmts ?? [], MethodCall::class) as $call) {
                    if (! $call->name instanceof Identifier || strtolower($call->name->toString()) !== 'create') {
                        continue;
                    }
                    $connectionCall = $call->var;

                    if (! $connectionCall instanceof StaticCall
                        || ! $connectionCall->class instanceof Name
                        || $connectionCall->class->toString() !== 'Illuminate\\Support\\Facades\\Schema'
                        || ! $connectionCall->name instanceof Identifier
                        || strtolower($connectionCall->name->toString()) !== 'connection') {
                        continue;
                    }
                    $connection = $this->value($connectionCall->args[0]->value ?? null, $variables);

                    if (! is_string($connection) || $connection === '') {
                        throw new LogicException('Pending migration uses an unresolved database connection: ' . basename($file));
                    }
                    $this->assertTableAvailable(
                        $this->value($call->args[0]->value ?? null, $variables),
                        Schema::connection($connection),
                        $file,
                    );
                }
            }
        }
    }

    private function assertTableAvailable(mixed $table, Builder $schema, string $file): void
    {
        if (! is_string($table) || ! preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*(?:\.[a-zA-Z_][a-zA-Z0-9_]*)?$/D', $table)) {
            throw new LogicException('Pending migration needs explicit table-name review before execution: ' . basename($file));
        }

        if ($schema->hasTable($table)) {
            throw new LogicException('Migration history requires reconciliation before upgrades: ' . basename($file) . ' creates existing table [' . $table . ']. Restore and verify a backup; do not fabricate migration history.');
        }
    }

    private function value(?Node $node, array $variables): mixed
    {
        if ($node instanceof StaticCall && $node->class instanceof Name
            && in_array($node->class->toString(), ['Modules\\Base\\Database\\ModuleTable', 'ModuleTable'], true)
            && $node->name instanceof Identifier && $node->name->toString() === 'name') {
            $table = $this->value($node->args[0]->value ?? null, $variables);
            $owner = $this->value($node->args[1]->value ?? null, $variables);

            return is_string($table) ? ModuleTable::name($table, is_string($owner) ? $owner : null) : null;
        }

        if ($node instanceof String_) {
            return $node->value;
        }

        if ($node instanceof FuncCall && $node->name instanceof Name && $node->name->toString() === 'config' && ($node->args[0]->value ?? null) instanceof String_) {
            return config($node->args[0]->value->value, $this->value($node->args[1]->value ?? null, $variables));
        }

        if ($node instanceof ArrayDimFetch && $node->var instanceof Variable && is_string($node->var->name) && $node->dim instanceof String_) {
            $array = $variables[$node->var->name] ?? null;

            return is_array($array) ? ($array[$node->dim->value] ?? null) : null;
        }

        return null;
    }
}
