<?php

declare(strict_types=1);

namespace Modules\Developer\Developer;

use Illuminate\Support\Str;
use Modules\Base\Database\ModuleMigrationCatalog;
use Modules\Base\Modules\ManifestLoader;
use Modules\Base\Modules\ModuleRegistry;
use PhpParser\Node;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;

readonly class FoundationInspector
{
    public function __construct(private ModuleRegistry $registry, private SourceDiscovery $sources) {}

    public function inspect(array $keys = ['base']): array
    {
        $loader = new ManifestLoader(base_path('Modules'));
        $loader->enabled((string) config('modules.activators.file.statuses-file', base_path('modules_statuses.json')), $this->registry);
        $findings = [];
        $exceptions = config('foundation.standards.exceptions', []);

        foreach ($keys as $key) {
            $module = $this->registry->get($key);
            $directory = module_path($module->moduleName);
            $manifest = json_decode(file_get_contents($directory . '/composer.json'), true, 512, JSON_THROW_ON_ERROR);
            $prefix = 'Modules\\' . $module->moduleName . '\\';

            if (($manifest['autoload']['psr-4'][$prefix] ?? null) !== 'app/' || ($manifest['autoload-dev']['psr-4'][$prefix . 'Tests\\'] ?? null) !== 'tests/') {
                $findings[] = [
                    'code' => 'autoload',
                    'path' => 'Modules/' . $module->moduleName . '/composer.json',
                    'reason' => 'Owned source and test namespaces must be discoverable.',
                ];
            }
            $migrations = $this->sources->files([$directory . '/database/migrations']);
            $relationships = app(MigrationRelationships::class);
            $catalog = app(ModuleMigrationCatalog::class);
            $constraints = [];

            foreach ($migrations as $file) {
                $constraints = $relationships->index($relationships->blocks(file_get_contents($file->getRealPath()), $file->getRealPath()), $catalog->ownership($file->getRealPath()), $constraints);
            }

            foreach ($this->sources->files([
                $directory . '/app',
                $directory . '/database/migrations',
            ], ['php'], ['.blade.php']) as $file) {
                $path = str_replace(base_path() . '/', '', $file->getRealPath());
                $findings = [
                    ...$findings,
                    ...$this->inspectSource(file_get_contents($file->getRealPath()), $path, $exceptions, $constraints, str_contains($path, '/migrations/') ? $catalog->ownership($file->getRealPath()) : 'both'),
                ];
            }
        }
        $xml = simplexml_load_file(base_path('phpunit.xml'));
        $directories = [];

        foreach ($xml->testsuites->testsuite as $suite) {
            foreach ($suite->directory as $directory) {
                if ((string) $directory['suffix'] === 'Test.php') {
                    $directories[] = trim((string) $directory, './');
                }
            }
        }

        if (! in_array('Modules', $directories, true)
            && ! in_array('Modules/*/tests', $directories, true)
            && array_diff(['Modules/*/tests/Unit', 'Modules/*/tests/Feature'], $directories) !== []) {
            $findings[] = [
                'code' => 'test-discovery',
                'path' => 'phpunit.xml',
                'reason' => 'Module-local tests are not recursively discovered.',
            ];
        }

        return $findings;
    }

    /** Reusable fixture boundary for newly generated/changed source. */
    public function inspectSource(string $source, string $path, array $exceptions = [], array $constraints = [], string $scope = 'both'): array
    {
        $findings = [];
        $add = static function (string $code, string $reason) use (&$findings, $path, $exceptions): void {
            if (trim((string) ($exceptions[$path][$code] ?? '')) === '') {
                $findings[] = compact('code', 'path', 'reason');
            }
        };
        $nodes = (new ParserFactory)
            ->createForNewestSupportedVersion()
            ->parse($source) ?? [];
        $traverser = new NodeTraverser;
        $traverser->addVisitor(new NameResolver);
        $nodes = $traverser->traverse($nodes);
        $finder = new NodeFinder;
        $references = [];
        $compatibilityKeys = [];

        foreach ($finder->findInstanceOf($nodes, ArrayItem::class) as $item) {
            if ($item->key instanceof String_ && $item->value instanceof ClassConstFetch && $item->value->class instanceof Name && str_starts_with($item->value->class->toString(), 'Modules\Base\\') && in_array($item->key->value, config('foundation.standards.morph_aliases', []), true)) {
                $compatibilityKeys[$item->key->value] = true;
            }
        }

        foreach ($finder->findInstanceOf($nodes, Name::class) as $node) {
            $references[] = $node->toString();
        }

        foreach ($finder->find($nodes, fn (Node $node): bool => $node instanceof String_ || $node instanceof Concat) as $node) {
            $literal = $this->literal($node);

            if ($literal !== null && ! isset($compatibilityKeys[$literal])) {
                $references[] = $literal;
            }
        }

        if (str_starts_with($path, 'Modules/Base/')) {
            foreach ($references as $reference) {
                if (preg_match('/^(?:App|Filament|BinaryTorch\\\\LaRecipe)\\\\/', $reference) || preg_match('/^Modules\\\\(?!Base\\\\)[A-Za-z]+\\\\/', $reference)) {
                    $add('neutral-boundary', 'Neutral Base references a concrete application, UI or business owner.');
                }

                foreach ($this->registry->all() as $module) {
                    if ($module->key !== 'base' && preg_match('/^' . preg_quote(strtolower((string) $module->moduleName), '/') . '::/', $reference)) {
                        $add('neutral-alias', 'Neutral Base uses a downstream view or translation alias.');
                    }
                }
            }
        }

        if (preg_match('#^Modules/([^/]+)/app/(.+)\.php$#', $path, $parts)) {
            $expected = 'Modules\\' . $parts[1] . '\\' . str_replace('/', '\\', dirname($parts[2]));
            $expected = rtrim($expected, '\.');

            foreach ($finder->findInstanceOf($nodes, ClassLike::class) as $class) {
                if ($class->name === null) {
                    continue;
                }
                $actual = isset($class->namespacedName) ? $class->namespacedName->toString() : (string) $class->name;

                if ($actual !== $expected . '\\' . basename($parts[2])) {
                    $add('namespace', 'Declared class and owned PSR-4 path disagree.');
                }
            }
        }

        if (str_contains($path, '/Models/') && preg_match('/\$table\s*=\s*[\'"]([^\'"]+)[\'"]/', $source, $table)) {
            $expected = Str::snake(Str::pluralStudly(pathinfo($path, PATHINFO_FILENAME)));

            if ($table[1] !== $expected) {
                $add('model-table', 'Explicit table override needs a documented interoperability reason.');
            }
        }

        if (preg_match('/Storage::disk\(\s*[\'"][^\'"]+[\'"]\s*\)/', $source)) {
            $add('default-disk', 'A fixed filesystem disk needs an owned private-storage/interoperability exception.');
        }

        if (str_contains($path, '/migrations/')) {
            $relationships = app(MigrationRelationships::class);
            $blocks = $relationships->blocks($source, $path);
            $constraints = $relationships->index($blocks, $scope, $constraints);

            foreach ($blocks as $block) {
                foreach ($block['manual'] as $field) {
                    if (! $relationships->constrained($field, $block['table'], $scope, $constraints)) {
                        $add('foreign-key:' . $field, 'Manual relationship column in ' . $block['table'] . ' requires an enforceable constraint in the same table/database, or a documented polymorphic/cross-database boundary.');
                    } else {
                        $add('foreign-type:' . $field, 'Manual integer relationship types must document retained parent-key compatibility.');
                    }
                }
            }
        }

        return array_values(array_unique($findings, SORT_REGULAR));
    }

    private function literal(Node $node): ?string
    {
        if ($node instanceof String_) {
            return $node->value;
        }

        if ($node instanceof Concat) {
            $left = $this->literal($node->left);
            $right = $this->literal($node->right);

            return $left !== null && $right !== null ? $left . $right : null;
        }

        return null;
    }
}
