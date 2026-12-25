<?php

declare(strict_types=1);

namespace Modules\Developer\Services;

use FilesystemIterator;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Modules\Developer\Developer\MigrationRelationships;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Property;
use PhpParser\Node\Stmt\TraitUse;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class ComplianceConventions
{
    public function inspectModule(string $directory, array $manifest): array
    {
        $module = $manifest['key'];
        $findings = [];
        $surfaces = $manifest['surfaces'] ?? [];
        $declared = [];

        if (! is_array($surfaces) || array_is_list($surfaces)
            || array_diff(['resources', 'pages', 'widgets', 'other'], array_keys($surfaces)) !== []) {
            return [$this->finding('AC-SURFACE-SCHEMA', 'module_contracts', 'ERROR', $module, $directory . '/module.json', 'Module surfaces must be grouped by resources, pages, widgets and other.')];
        }
        $widgetIds = [];
        $surfaceIds = [];
        $classes = [];

        foreach (['resources', 'pages', 'widgets', 'other'] as $group) {
            if (! is_array($surfaces[$group] ?? null) || ! array_is_list($surfaces[$group])) {
                $findings[] = $this->finding('AC-SURFACE-SCHEMA', 'module_contracts', 'ERROR', $module, $directory . '/module.json', 'Surface group must be a list: ' . $group . '.');

                continue;
            }

            foreach ($surfaces[$group] as $surface) {
                if (! is_array($surface)) {
                    $findings[] = $this->finding('AC-SURFACE-SCHEMA', 'module_contracts', 'ERROR', $module, $directory . '/module.json', 'Surface entries must be objects.');

                    continue;
                }
                $key = $surface['key'] ?? null;
                $class = $surface['class'] ?? null;

                if (! is_string($key) || isset($surfaceIds[$key])) {
                    $findings[] = $this->finding('AC-SURFACE-DUPLICATE', 'module_contracts', 'ERROR', $module, $directory . '/module.json', 'Missing or duplicated surface key.');
                }
                $surfaceIds[is_string($key) ? $key : ''] = true;

                if (is_string($class) && $class !== '') {
                    $declared[] = $class;

                    if (isset($classes[$class]) && $group !== 'other') {
                        $findings[] = $this->finding('AC-SURFACE-CLASS-DUPLICATE', 'module_contracts', 'ERROR', $module, $directory . '/module.json', 'Duplicate declared Filament class: ' . $class . '.');
                    }
                    $classes[$class] = true;
                }

                if ($group !== 'widgets') {
                    continue;
                }
                $key = $surface['widgetKey'] ?? $surface['key'] ?? '';

                if (isset($widgetIds[$key])) {
                    $findings[] = $this->finding('AC-WIDGET-DUPLICATE', 'widgets', 'ERROR', $module, $directory . '/module.json', 'Duplicate widget registry ID ' . $key . '.');
                }
                $widgetIds[$key] = true;
                $permission = $surface['permissions'] ?? [];

                if (! is_string($surface['class'] ?? null) || empty($surface['panels'])
                    || ! is_array($permission)
                    || (isset($surface['size']) && ($surface['refreshSeconds'] ?? 60) < 30)) {
                    $findings[] = $this->finding('AC-WIDGET-METADATA', 'widgets', 'ERROR', $module, $directory . '/module.json', 'Invalid widget class, permission binding, panels or refresh settings: ' . $key . '.');
                }
            }
        }
        $configIds = [];

        foreach ($manifest['configuration'] ?? [] as $setting) {
            if (isset($configIds[$setting['key']])) {
                $findings[] = $this->finding('AC-CONFIG-DUPLICATE', 'configuration', 'ERROR', $module, $directory . '/module.json', 'Duplicate owned configuration key ' . $setting['key'] . '.');
            }
            $configIds[$setting['key']] = true;
        }

        $documentationFile = $directory . '/docs/developer-manifest.json';
        $documentation = $manifest['documentation'] ?? (is_file($documentationFile) ? json_decode(file_get_contents($documentationFile), true, 512, JSON_THROW_ON_ERROR)['pages'] : []);

        foreach ($documentation as $page) {
            if (($page['audience'] ?? null) === 'public' && preg_match('/developer|(?:^|-)kt(?:-|$)|operations|configuration/', $page['key'])) {
                $findings[] = $this->finding('AC-DOCS-PRIVATE', 'documentation', 'ERROR', $module, $documentationFile, 'Technical documentation is declared public: ' . $page['key'] . '.');
            }
        }

        foreach ([
            'README.md',
            'docs/overview.md',
            'docs/flows.md',
            'docs/developer-kt.md',
            'docs/operations.md',
            'docs/configuration.md',
            'docs/permissions.md',
            'docs/widgets.md',
            'docs/testing.md',
        ] as $topic) {
            $path = $directory . '/' . $topic;

            if (! is_file($path)) {
                foreach ($documentation as $page) {
                    if (str_ends_with($page['key'], '-' . basename($topic, '.md'))) {
                        $path = base_path($page['source']);

                        break;
                    }
                }
            }

            if (! is_file($path)) {
                $findings[] = $this->finding('AC-DOCS-TOPIC', 'documentation', 'ERROR', $module, $path, 'Required module topic is missing.');

                continue;
            }
            $findings = [...$findings, ...$this->inspectMarkdown(file_get_contents($path), $path, $module)];
        }
        $sourceRoot = $directory . '/app';

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($sourceRoot, FilesystemIterator::SKIP_DOTS)) as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }
            $path = $file->getPathname();
            $source = file_get_contents($path);
            $findings = [...$findings, ...$this->inspectSource($source, $path, $module)];

            if (! preg_match('#/app/(?:Filament/(?:Resources|Pages|Widgets)|Console|Jobs|Listeners)/#', $path)) {
                continue;
            }
            $nodes = (new ParserFactory)->createForNewestSupportedVersion()->parse($source) ?? [];
            $finder = new NodeFinder;

            foreach ($finder->findInstanceOf($nodes, Class_::class) as $class) {
                if (! $class->name || $class->isAbstract()) {
                    continue;
                }
                $relative = substr($path, strlen($sourceRoot) + 1, -4);
                $name = 'Modules\\' . $manifest['name'] . '\\' . str_replace('/', '\\', $relative);

                if (! in_array($name, $declared, true)) {
                    $findings[] = $this->finding('AC-SURFACE-UNDECLARED', 'module_contracts', 'WARNING', $module, $path, 'Discovered executable class is absent from the surface inventory: ' . $name . '. Reconcile routes/registration and availability before treating it as delivered.');
                }
            }
        }

        $configFiles = glob($directory . '/config/*.php');

        foreach (($configFiles ? $configFiles : []) as $path) {
            $findings = [...$findings, ...$this->inspectSource(file_get_contents($path), $path, $module)];
        }

        return $findings;
    }

    public function inspectSource(string $source, string $path, string $module): array
    {
        $findings = [];
        $nodes = (new ParserFactory)->createForNewestSupportedVersion()->parse($source) ?? [];
        $finder = new NodeFinder;
        $validationItems = [];

        foreach ($finder->findInstanceOf($nodes, FuncCall::class) as $call) {
            if ($call->name instanceof Name && strtolower($call->name->toString()) === 'validator' && ($call->args[1]->value ?? null) instanceof Array_) {
                foreach ($finder->findInstanceOf($call->args[1]->value, ArrayItem::class) as $ruleItem) {
                    $validationItems[spl_object_id($ruleItem)] = true;
                }
            }
        }

        foreach ($finder->findInstanceOf($nodes, ArrayItem::class) as $item) {
            if (! $item->key instanceof String_) {
                continue;
            }
            $key = $item->key->value;

            if (! isset($validationItems[spl_object_id($item)]) && preg_match('/^(?:password|secret|api_key|access_token|private_key)$/', $key) && $item->value instanceof String_ && strlen($item->value->value) >= 12) {
                $findings[] = $this->finding('AC-SECRET-LITERAL', 'configuration', 'ERROR', $module, $path, 'A secret-like configuration field contains a literal value; rotate and move it to the owning secret configuration without reporting its content.');
            }

            if ($key === 'diagnostics' && $item->value instanceof Array_) {
                foreach ($item->value->items as $setting) {
                    if (! $setting->key instanceof String_ || $setting->key->value !== 'enabled') {
                        continue;
                    }
                    $value = $setting->value;

                    if ($value instanceof FuncCall && $value->name instanceof Name && $value->name->toString() === 'env') {
                        $value = $value->args[1]->value ?? null;
                    }

                    if ($value instanceof ConstFetch && strtolower($value->name->toString()) === 'true') {
                        $findings[] = $this->finding('AC-DIAGNOSTIC-DEFAULT', 'configuration', 'ERROR', $module, $path, 'Optional diagnostic global default is enabled; deployment must opt in explicitly.');
                    }
                }
            }
        }

        if (str_contains($path, '/Models/')) {
            foreach ($finder->findInstanceOf($nodes, Property::class) as $property) {
                foreach ($property->props as $prop) {
                    if ($prop->name->toString() === 'table' && $prop->default instanceof String_ && $prop->default->value === Str::snake(Str::pluralStudly(pathinfo($path, PATHINFO_FILENAME)))) {
                        $findings[] = $this->finding('AC-TABLE-REDUNDANT', 'module_contracts', 'WARNING', $module, $path, 'The explicit table matches Eloquent inference; remove after checking inheritance/consumers.');
                    }
                }
            }
        }

        if (str_contains($path, '/Filament/Widgets/')) {
            $traits = array_map(fn (TraitUse $use): string => implode(',', array_map(fn (Name $name): string => $name->getLast(), $use->traits)), $finder->findInstanceOf($nodes, TraitUse::class));
            $methods = array_map(fn (ClassMethod $method): string => $method->name->toString(), $finder->findInstanceOf($nodes, ClassMethod::class));

            if (! str_contains(implode(',', $traits), 'AuthorizesWidget') && ! in_array('hydrate', $methods, true)) {
                $findings[] = $this->finding('AC-WIDGET-BACKEND-REVIEW', 'widgets', 'WARNING', $module, $path, 'Widget lacks the shared hydrate authorization concern or a local hydrate method. Review inherited backend/data-query authority and attach revocation fixtures; navigation visibility is insufficient.');
            }

            foreach ($finder->findInstanceOf($nodes, Property::class) as $property) {
                foreach ($property->props as $prop) {
                    if ($prop->name->toString() === 'pollingInterval' && $prop->default instanceof String_ && preg_match('/^(\d+)s$/D', $prop->default->value, $seconds) && (int) $seconds[1] < 30) {
                        $findings[] = $this->finding('AC-WIDGET-POLLING', 'widgets', 'WARNING', $module, $path, 'Widget polls more often than the30-second review threshold; justify measured load and scope or use a slower refresh.');
                    }
                }
            }
        }

        if (str_contains($path, '/CMS/') && preg_match('/dietercoopman(?:\\\\|\/smart)/i', $source)) {
            $findings[] = $this->finding('AC-SMART-REFERENCE', 'cms_parity', 'ERROR', $module, $path, 'Legacy Smart runtime reference requires owned parity and reviewed dependency removal.');
        }

        return $findings;
    }

    public function inspectMarkdown(string $source, string $path, string $module): array
    {
        $findings = [];
        preg_match_all('/(?<!!)\[[^\]]+\]\(([^\s)]+)\)/', $source, $matches);

        foreach ($matches[1] as $target) {
            if (preg_match('#^(?:[a-z]+:|/|\#)#i', $target)) {
                continue;
            }
            $relative = explode('#', $target)[0];

            if (! is_file(dirname($path) . '/' . $relative)) {
                $findings[] = $this->finding('AC-DOCS-LINK', 'documentation', 'ERROR', $module, $path, 'Relative documentation link is stale: ' . $target . '.');
            }
        }

        return $findings;
    }

    public function inspectNotificationCatalogue(array $catalogue): array
    {
        $flows = $catalogue['flows'] ?? null;

        if (! is_array($flows) || ! array_is_list($flows) || count($flows) > 5000) {
            throw new InvalidArgumentException('Notification flow catalogue must be a bounded list.');
        }
        $findings = [];
        $ids = [];

        foreach ($flows as $flow) {
            $id = is_array($flow) && is_string($flow['id'] ?? null) ? $flow['id'] : 'missing-id';
            $owner = is_array($flow) && is_string($flow['owner'] ?? null) ? $flow['owner'] : 'application';
            $reason = null;

            if (isset($ids[$id])) {
                $reason = 'Duplicate notification flow ID ' . $id . '; digest/replay policies need one accountable declaration.';
            } elseif (! is_array($flow) || $id === 'missing-id' || ! (bool) ($flow['owner'] ?? null) || ! is_bool($flow['required'] ?? null) || ! is_string($flow['mode'] ?? null) || ! (bool) ($flow['recipient_strategy'] ?? null) || ! is_array($flow['channels'] ?? null) || ! array_is_list($flow['channels']) || ! (bool) ($flow['audit_fields'] ?? null)) {
                $reason = 'Notification flow ' . $id . ' lacks owner, required flag, mode, recipient strategy, channels or audit fields.';
            } elseif ($flow['required'] && $flow['mode'] === 'Off') {
                $reason = 'Required notification flow ' . $id . ' is declared Off; document the minimum delivery/release gate.';
            }
            $ids[$id] = true;

            if ($reason) {
                $findings[] = $this->finding('AC-NOTIFICATION-CATALOGUE', 'notifications_payments', 'ERROR', $owner, 'docs/execution/notification-flows.json', $reason);
            }
        }

        return $findings;
    }

    public function inspectMigrations(array $paths): array
    {
        $tables = [];
        $names = [];
        $findings = [];
        $relationships = app(MigrationRelationships::class);
        $constraints = [];
        $parsed = [];

        // Additive migrations enforce the same table only in their declared databases.
        foreach ($paths as $path => $context) {
            if (! in_array($context, ['central', 'tenant', 'both'], true)) {
                continue;
            }
            $source = file_get_contents($path);
            $parsed[$path] = (new ParserFactory)->createForNewestSupportedVersion()->parse($source) ?? [];
            $constraints = $relationships->index($relationships->blocks($source, $path), $context, $constraints);
        }

        foreach ($paths as $path => $context) {
            $name = basename($path);

            if (isset($names[$name]) && realpath($names[$name]) !== realpath($path)) {
                $findings[] = $this->finding('AC-MIGRATION-NAME-DUPLICATE', 'module_contracts', 'ERROR', $this->module($path), $path, 'Migration filename duplicates ' . $this->relative($names[$name]) . '; native migration history uses this name.');
            }
            $names[$name] = $path;

            if (! in_array($context, ['central', 'tenant', 'both'], true)) {
                $findings[] = $this->finding('AC-MIGRATION-SCOPE', 'module_contracts', 'ERROR', $this->module($path), $path, 'Migration has no valid central/tenant/shared database ownership.');

                continue;
            }
            $nodes = $parsed[$path];

            foreach ((new NodeFinder)->findInstanceOf($nodes, StaticCall::class) as $call) {
                if (! $call->class instanceof Name || ! in_array($call->class->getLast(), ['Schema'], true) || ! $call->name instanceof Identifier || $call->name->toString() !== 'create') {
                    continue;
                }
                $table = $relationships->tableName($call->args[0]->value ?? null);

                if ($table === null) {
                    continue;
                }
                $closure = $call->args[1]->value ?? null;

                if ($closure instanceof Closure) {
                    $findings = [...$findings, ...$this->inspectTypedConstraints($closure, $table, $path, $context, $constraints)];
                }

                foreach ($context === 'both' ? ['central', 'tenant'] : [$context] as $scope) {
                    $key = $scope . ':' . $table;

                    if (isset($tables[$key])) {
                        $findings[] = $this->finding('AC-MIGRATION-DUPLICATE', 'module_contracts', 'ERROR', $this->module($path), $path, 'Duplicate table creation in ' . $scope . ' scope; also declared by ' . $this->relative($tables[$key]) . '.');
                    }
                    $tables[$key] = $path;
                }
            }
        }

        return $findings;
    }

    private function finding(string $rule, string $category, string $severity, string $module, string $path, string $reason): array
    {
        return ComplianceReport::finding($rule, $category, $severity, $module, $this->relative($path), $reason);
    }

    private function inspectTypedConstraints(Closure $closure, string $table, string $path, string $scope, array $constraints): array
    {
        $typed = [];

        foreach ((new NodeFinder)->findInstanceOf($closure->stmts, MethodCall::class) as $method) {
            if ($method->name instanceof Identifier
                && in_array($method->name->toString(), ['foreignId', 'foreignUuid', 'foreignUlid'], true)
                && ($method->args[0]->value ?? null) instanceof String_) {
                $typed[$method->args[0]->value->value] = true;
            }
        }
        $findings = [];
        $exceptions = config('foundation.standards.exceptions', []);
        $relationships = app(MigrationRelationships::class);

        foreach ($typed as $column => $_) {
            if (! $relationships->constrained($column, $table, $scope, $constraints)
                && trim((string) ($exceptions[$this->relative($path)]['foreign-key:' . $column] ?? '')) === '') {
                $findings[] = $this->finding('AC-FK-TYPED-UNCONSTRAINED:' . strtoupper($column), 'module_contracts', 'ERROR', $this->module($path), $path, 'Typed relationship column ' . $column . ' in ' . $scope . ':' . $table . ' has no declared constraint in the same table/database create or additive migrations; the helper alone is not enforcement.');
            }
        }

        return $findings;
    }

    private function relative(string $path): string
    {
        return str_starts_with($path, base_path() . '/') ? substr($path, strlen(base_path()) + 1) : $path;
    }

    private function module(string $path): string
    {
        return preg_match('#Modules/([^/]+)/#', $path, $matches) ? strtolower($matches[1]) : 'application';
    }
}
