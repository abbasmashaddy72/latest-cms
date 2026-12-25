<?php

declare(strict_types=1);

namespace Modules\Developer\Services;

use FilesystemIterator;
use InvalidArgumentException;
use Modules\Base\Database\ModuleMigrationCatalog;
use Modules\Base\Modules\ManifestLoader;
use Modules\Base\Modules\ModuleRegistry;
use Modules\Developer\Developer\FoundationInspector;
use PhpParser\Node;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Declare_;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\GroupUse;
use PhpParser\Node\Stmt\Namespace_;
use PhpParser\Node\Stmt\Nop;
use PhpParser\Node\Stmt\Use_;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\ParserFactory;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Throwable;

class ArchitectureAnalyzer
{
    public const VERSION = '1.3.1';

    public const CATEGORIES = [
        'module_contracts',
        'dependency_graph',
        'ownership',
        'composer',
        'root_composition',
        'laravel_upgrade',
        'filament_upgrade',
        'tenancy',
        'authorization',
        'lob_duplication',
        'cms_parity',
        'notifications_payments',
        'performance',
        'failures',
        'packages',
        'documentation',
        'widgets',
        'configuration',
        'test_evidence',
        'requirement_coverage',
    ];

    public function run(?string $evidencePath = null, ?callable $progress = null): array
    {
        $registry = app(ModuleRegistry::class);
        $findings = [];
        $categories = array_fill_keys(self::CATEGORIES, ['status' => 'unknown', 'basis' => 'No current dynamic evidence is attached.']);
        $sourceHash = app(SourceIdentity::class)->hash();
        $evidence = app(AcceptanceEvidence::class)->read($evidencePath, $sourceHash);

        if ($progress !== null) {
            $progress('scanning_foundations', 27);
        }

        foreach ($evidence['problems'] as $problem) {
            $findings[] = $this->finding('AC-EVIDENCE-INTEGRITY', 'test_evidence', 'ERROR', 'application', 'storage/generated/evidence/acceptance', $problem);
        }

        try {
            (new ManifestLoader(base_path('Modules')))->enabled(base_path('modules_statuses.json'), $registry);
            $categories['dependency_graph'] = ['status' => 'static_checked', 'basis' => 'Canonical catalogue graph validation'];
        } catch (Throwable $exception) {
            $findings[] = $this->finding('AC-GRAPH-001', 'dependency_graph', 'CRITICAL', 'application', 'modules_statuses.json', 'Module graph failed validation: ' . $exception->getMessage());
        }

        try {
            foreach (app(FoundationInspector::class)->inspect(array_keys($registry->all())) as $finding) {
                $findings[] = $this->finding('AC-FOUNDATION-' . strtoupper($finding['code']), 'module_contracts', 'ERROR', $this->module($finding['path']), $finding['path'], $finding['reason']);
            }
        } catch (Throwable $exception) {
            $findings[] = $this->finding('AC-SCAN-001', 'module_contracts', 'ERROR', 'application', 'Modules', 'Foundation scan is incomplete: ' . $exception->getMessage());
        }

        foreach (['app', 'bootstrap', 'config', 'routes'] as $rootDirectory) {
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path($rootDirectory), FilesystemIterator::SKIP_DOTS));

            foreach ($iterator as $file) {
                if ($file->isFile() && $file->getExtension() === 'php' && ! str_contains($file->getPathname(), '/cache/')) {
                    $path = substr($file->getPathname(), strlen(base_path()) + 1);

                    try {
                        $findings = [...$findings, ...$this->inspectRootSource(file_get_contents($file->getPathname()), $path)];
                    } catch (Throwable $exception) {
                        $findings[] = $this->finding('AC-ROOT-PARSE', 'root_composition', 'ERROR', 'application', $path, 'Root source could not be inspected: ' . $exception->getMessage());
                    }
                }
            }
        }
        $categories['root_composition'] = [
            'status' => 'static_checked',
            'basis' => 'AST checks for root persistence ownership and runtime environment reads; integration adapters remain explicit product composition.',
        ];
        $packageOwners = [];
        $signatures = [];
        $migrationPaths = [];
        $migrationCatalog = app(ModuleMigrationCatalog::class);

        $migrationFiles = glob(database_path('migrations/*.php'));

        foreach (($migrationFiles ? $migrationFiles : []) as $migration) {
            $migrationPaths[$migration] = $migrationCatalog->ownership($migration);
        }
        $conventions = app(ComplianceConventions::class);

        $registeredModules = $registry->all();
        $moduleCount = max(1, count($registeredModules));
        $moduleIndex = 0;

        foreach ($registeredModules as $module) {
            $moduleIndex++;

            if ($progress !== null) {
                $progress('scanning_modules', 35 + (int) floor(40 * $moduleIndex / $moduleCount));
            }

            $directory = module_path($module->moduleName);
            $manifest = json_decode(file_get_contents($directory . '/module.json'), true, 512, JSON_THROW_ON_ERROR);

            try {
                $findings = [...$findings, ...$conventions->inspectModule($directory, $manifest)];

                if (is_dir($directory . '/database/migrations')) {
                    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory . '/database/migrations', FilesystemIterator::SKIP_DOTS)) as $migration) {
                        if ($migration->isFile() && $migration->getExtension() === 'php') {
                            $migrationPaths[$migration->getPathname()] = $migrationCatalog->ownership($migration->getPathname());
                        }
                    }
                }
            } catch (Throwable $exception) {
                $findings[] = $this->finding('AC-CONVENTIONS-SCAN', 'module_contracts', 'ERROR', $module->key, 'Modules/' . $module->moduleName, 'Convention/surface scan incomplete: ' . $exception->getMessage());
            }

            foreach (['README.md', 'docs/overview.md', 'docs/flows.md', 'docs/developer-kt.md', 'docs/operations.md'] as $topic) {
                $path = $directory . '/' . $topic;

                if (! is_file($path)) {
                    foreach ($module->documentation as $page) {
                        if (str_ends_with($page->key, '-' . basename($topic, '.md'))) {
                            $path = base_path($page->source);

                            break;
                        }
                    }
                }

                try {
                    $document = is_file($path) ? file_get_contents($path) : false;
                } catch (Throwable) {
                    $document = false;
                }

                if (! is_string($document) || strlen(trim($document)) < 250 || preg_match('/TODO|replace this|placeholder/i', $document)) {
                    $findings[] = $this->finding('AC-DOCS-001', 'documentation', 'ERROR', $module->key, 'Modules/' . $module->moduleName . '/' . $topic, 'Required authored documentation is missing, brief or unfinished.');
                }
            }
            $composerPath = $directory . '/composer.json';
            $composer = json_decode(file_get_contents($composerPath), true, 512, JSON_THROW_ON_ERROR);

            foreach (array_keys($composer['require'] ?? []) as $package) {
                if ($package !== 'php' && ! str_starts_with($package, 'ext-')) {
                    $packageOwners[$package][] = $module->key;
                }
            }

            $surfaceGroups = $manifest['surfaces'] ?? null;
            $validGroups = is_array($surfaceGroups) && ! array_is_list($surfaceGroups)
                && array_diff(['resources', 'pages', 'widgets', 'other'], array_keys($surfaceGroups)) === [];

            if (! $validGroups || count(array_filter($surfaceGroups, static fn (mixed $entries): bool => ! is_array($entries) || ! array_is_list($entries))) > 0
                || array_sum(array_map('count', $surfaceGroups)) === 0) {
                $findings[] = $this->finding('AC-SURFACE-001', 'module_contracts', 'WARNING', $module->key, 'Modules/' . $module->moduleName . '/module.json', 'No declared surface inventory exists; installed surfaces need reconciliation.');
            }
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory . '/app', FilesystemIterator::SKIP_DOTS));

            foreach ($iterator as $file) {
                if (! $file->isFile() || $file->getExtension() !== 'php') {
                    continue;
                }
                $path = substr($file->getPathname(), strlen(base_path()) + 1);
                $source = file_get_contents($file->getPathname());

                try {
                    $findings = [
                        ...$findings,
                        ...$this->inspectSource($source, $path, $module->key, $module->hardDependencies(), $module->optional),
                    ];
                } catch (Throwable $exception) {
                    $findings[] = $this->finding('AC-SOURCE-PARSE', 'module_contracts', 'ERROR', $module->key, $path, 'Module source could not be inspected: ' . $exception->getMessage());
                }

                if (str_contains($path, '/Filament/') && strlen($source) > 500) {
                    $normalized = preg_replace('/\b(?:Motor|Health|Life|SME|InMotor|InHealth|InLife|InSME)\b/', 'LOB', $source);
                    $signature = hash('sha256', preg_replace('/\s+/', '', $normalized));

                    if (isset($signatures[$signature]) && $signatures[$signature] !== $path) {
                        $findings[] = $this->finding('AC-LOB-001', 'lob_duplication', 'WARNING', $module->key, $path, 'Normalized LOB source duplicates ' . $signatures[$signature] . '; review shared semantics.');
                    }
                    $signatures[$signature] = $path;
                }
            }
        }
        $findings = [
            ...$findings,
            ...$conventions->inspectMigrations($migrationPaths),
            ...$conventions->inspectMarkdown(file_get_contents(base_path('README.md')), base_path('README.md'), 'application'),
        ];

        try {
            $notifications = json_decode(file_get_contents(base_path('docs/execution/notification-flows.json')), true, 32, JSON_THROW_ON_ERROR);
            $findings = [...$findings, ...$conventions->inspectNotificationCatalogue($notifications)];
        } catch (Throwable $exception) {
            $findings[] = $this->finding('AC-NOTIFICATION-SCAN', 'notifications_payments', 'ERROR', 'application', 'docs/execution/notification-flows.json', 'Notification policy scan incomplete: ' . $exception->getMessage());
        }

        if ($progress !== null) {
            $progress('validating_requirements', 82);
        }

        try {
            $matrix = json_decode(file_get_contents(base_path('docs/execution/requirements.json')), true, 32, JSON_THROW_ON_ERROR);
            $coverage = app(RequirementCoverage::class)->inspect($matrix, $sourceHash);
            $findings = [...$findings, ...$coverage['findings']];
            unset($coverage['findings']);
        } catch (Throwable $exception) {
            $coverage = ['status' => 'unknown'];
            $findings[] = $this->finding('AC-COVERAGE-SCAN', 'requirement_coverage', 'ERROR', 'application', 'docs/execution/requirements.json', 'Coverage inspection failed: ' . $exception->getMessage());
        }

        foreach ($packageOwners as $package => $owners) {
            if (count($owners) > 1) {
                $findings[] = $this->finding('AC-COMPOSER-001', 'composer', 'WARNING', implode(',', $owners), 'Modules/*/composer.json', 'Multiple dependency owners declare ' . $package . '.');
            }
        }
        $lock = json_decode(file_get_contents(base_path('composer.lock')), true, 512, JSON_THROW_ON_ERROR);

        foreach ($lock['packages'] ?? [] as $package) {
            if ((bool) ($package['abandoned'] ?? null) || $package['name'] === 'dietercoopman/smart') {
                $findings[] = $this->finding('AC-PACKAGE-001', 'packages', 'ERROR', 'application', 'composer.lock', $package['name'] . ' requires replacement/parity and a controlled lock update.');
            }
        }

        foreach ([
            'module_contracts',
            'ownership',
            'composer',
            'packages',
            'documentation',
            'lob_duplication',
            'configuration',
            'requirement_coverage',
        ] as $category) {
            $categories[$category] = ['status' => 'static_checked', 'basis' => 'Source/manifest checks; runtime behavior is not inferred.'];
        }

        $unverifiedCategories = [];

        foreach (AcceptanceEvidence::REQUIRED as $category => $required) {
            $observed = array_intersect_key($evidence['checks'], array_flip($required));
            $missing = array_values(array_filter($required, fn (string $id): bool => ! isset($observed[$id])));
            $unsuccessful = array_values(array_filter($required, fn (string $id): bool => isset($observed[$id]) && $observed[$id]['status'] !== 'passed'));
            $failed = array_values(array_filter($unsuccessful, fn (string $id): bool => $observed[$id]['status'] === 'failed'));
            $status = $failed !== [] ? 'failed' : (($missing !== [] || $unsuccessful !== []) ? 'unknown' : 'evidence_attached');
            $categories[$category] = [
                'status' => $status,
                'static_analysis' => $categories[$category]['status'] ?? 'not_checked',
                'basis' => $status === 'evidence_attached'
                    ? 'Current, source-matched runner checks are attached.'
                    : 'Pending checks: ' . implode(', ', [...$missing, ...$unsuccessful]),
                'missing_checks' => $missing,
                'unsuccessful_checks' => $unsuccessful,
                'evidence' => $observed,
            ];

            if ($status !== 'evidence_attached') {
                $unverifiedCategories[] = $category;
            }
        }

        // The gate remains incomplete, but do not fabricate twenty nearly
        // identical source findings when one evidence prerequisite is absent.
        if ($unverifiedCategories !== []) {
            $findings[] = $this->finding(
                'AC-EVIDENCE-INCOMPLETE',
                'test_evidence',
                'ERROR',
                'application',
                'storage/generated/evidence/acceptance',
                'Acceptance evidence is incomplete for ' . count($unverifiedCategories) . ' categories. Open each category for missing or unsuccessful check IDs.'
            );
        }

        if ($progress !== null) {
            $progress('summarizing', 91);
        }

        $findings = array_values(array_reduce($findings, function (array $items, array $finding): array {
            $items[$finding['fingerprint']] = $finding;

            return $items;
        }, []));
        $blocking = count(array_filter($findings, fn (array $finding): bool => in_array($finding['severity'], ['ERROR', 'CRITICAL'], true)));

        return app(ComplianceReport::class)->summarize([
            'analyzer_version' => self::VERSION,
            'generated_at' => now()->toIso8601String(),
            'source_hash' => $sourceHash,
            'categories' => $categories,
            'findings' => $findings,
            'blocking_count' => $blocking,
            'evidence_problems' => $evidence['problems'],
            'evidence_notice' => $evidence['notice'] ?? null,
            'evidence_manifests' => $evidence['manifests'] ?? [],
            'evidence_check_count' => count($evidence['checks']),
            'requirement_coverage' => $coverage,
            'verdict' => 'incomplete',
            'limitations' => [
                'Static checks cannot establish tenant isolation or runtime safety.',
                'Attached runner results remain reviewable evidence, not proof inferred from source.',
                'No informational score is used to override unknown or blocking checks.',
                'Accepted exceptions in the findings store do not suppress required CLI/release findings.',
            ],
        ]);
    }

    public function inspectSource(string $source, string $path, string $module, array $dependencies = [], array $optional = []): array
    {
        $findings = [];
        $nodes = (new ParserFactory)->createForNewestSupportedVersion()->parse($source) ?? [];
        $traverser = new NodeTraverser;
        $traverser->addVisitor(new NameResolver);
        $nodes = $traverser->traverse($nodes);
        $finder = new NodeFinder;
        $compatibilityAlias = $module !== 'base' && $this->compatibilityAlias($nodes, $path, $source);
        $references = array_map(fn (Name $node): string => $node->toString(), $finder->findInstanceOf($nodes, Name::class));

        foreach ($finder->findInstanceOf($nodes, String_::class) as $literal) {
            $references[] = $literal->value;
        }

        foreach (array_unique($references) as $reference) {
            if ($module !== 'payment' && preg_match('/^Razorpay\\\\Api(?:\\\\|$)/', $reference)) {
                $findings[] = $this->finding('AC-PAYMENT-TRANSPORT', 'notifications_payments', 'ERROR', $module, $path, 'Provider-specific Razorpay transport belongs to Payment; consumers use its public contracts.');
            }

            if (! preg_match('/^Modules\\\\([^\\\\]+)\\\\/', $reference, $match)) {
                continue;
            }

            try {
                $target = app(ModuleRegistry::class)->get(strtolower($match[1]));
            } catch (Throwable) {
                continue;
            }

            if ($target->key === $module || $target->key === 'base') {
                continue;
            }

            $publicContract = preg_match('/\\\\(?:Contracts|DTOs|Events)\\\\/', $reference) === 1;

            if (in_array($module, ['base', 'filament', 'tenant', 'iam', 'security', 'developer'], true) && in_array($target->type, ['business', 'core'], true) && (! $publicContract || $module === 'base') && ! in_array($target->key, ['iam', 'tenant', 'filament', 'security', 'developer'], true)) {
                $findings[] = $compatibilityAlias
                    ? $this->finding('AC-COMPATIBILITY-ALIAS', 'ownership', 'WARNING', $module, $path, 'Alias-only compatibility bridge to ' . $target->key . '; remove in 2.0 after consumer migration. Runtime compatibility remains unverified.')
                    : $this->finding('AC-OWNERSHIP-001', 'ownership', $module === 'base' ? 'CRITICAL' : 'ERROR', $module, $path, 'Infrastructure references concrete business owner ' . $target->key . '.');
            } elseif (! in_array($target->key, [...$dependencies, ...$optional], true)) {
                $findings[] = $this->finding('AC-DEPENDENCY-001', 'ownership', 'WARNING', $module, $path, 'Referenced owner ' . $target->key . ' is undeclared.');
            }
        }

        foreach ($finder->findInstanceOf($nodes, FuncCall::class) as $call) {
            if ($call->name instanceof Name && $call->name->toString() === 'env' && ! str_contains($path, '/config/')) {
                $findings[] = $this->finding('AC-CONFIG-001', 'configuration', 'ERROR', $module, $path, 'Runtime environment reads must be owned configuration values.');
            }
        }

        if (str_contains($path, '/CMS/') && preg_match('/Razorpay|razorpay\/razorpay/i', $source)) {
            $findings[] = $this->finding('AC-CMS-PAYMENT-001', 'notifications_payments', 'ERROR', $module, $path, 'CMS retains payment transport ownership.');
        }

        $moduleGateCalls = $finder->find($nodes, fn (Node $node): bool => $node instanceof MethodCall && $node->name instanceof Identifier && $node->name->toString() === 'hasModule');

        if ($moduleGateCalls && ! str_contains($path, '/Models/Tenant.php')) {
            $findings[] = $this->finding('AC-GATING-001', 'module_contracts', 'WARNING', $module, $path, 'Compatibility module gating wrapper needs documented scope or canonical resolver integration.');
        }

        return $findings;
    }

    public function inspectRootSource(string $source, string $path): array
    {
        $nodes = (new ParserFactory)->createForNewestSupportedVersion()->parse($source) ?? [];
        $traverser = new NodeTraverser;
        $traverser->addVisitor(new NameResolver);
        $nodes = $traverser->traverse($nodes);
        $finder = new NodeFinder;
        $findings = [];

        foreach ($finder->findInstanceOf($nodes, FuncCall::class) as $call) {
            if ($call->name instanceof Name && $call->name->toString() === 'env' && ! str_starts_with($path, 'config/')) {
                $findings[] = $this->finding('AC-ROOT-CONFIG', 'configuration', 'ERROR', 'application', $path, 'Root runtime environment reads must be owned configuration values.');
            }
        }
        $businessReferences = [];

        $references = [
            ...array_map(fn (Name $name): string => $name->toString(), $finder->findInstanceOf($nodes, Name::class)),
            ...array_map(fn (String_ $value): string => $value->value, $finder->findInstanceOf($nodes, String_::class)),
        ];

        foreach (array_unique($references) as $reference) {
            if (preg_match('/^Modules\\\\([^\\\\]+)\\\\Models\\\\/', $reference, $match)) {
                try {
                    $owner = app(ModuleRegistry::class)->get(strtolower($match[1]));

                    if (in_array($owner->type, ['business', 'core'], true)) {
                        $businessReferences[] = $owner->key;
                    }
                } catch (InvalidArgumentException) {
                    $findings[] = $this->finding('AC-ROOT-UNKNOWN-OWNER', 'root_composition', 'ERROR', 'application', $path, 'Root references an unregistered model owner.');
                }
            }
        }
        $persistence = $finder->find($nodes, fn (Node $node): bool => ($node instanceof MethodCall || $node instanceof StaticCall) && $node->name instanceof Identifier && in_array($node->name->toString(), [
            'create',
            'save',
            'saveQuietly',
            'updateOrCreate',
            'firstOrCreate',
            'insert',
            'delete',
            'forceDelete',
            'update',
        ], true));

        if ($businessReferences && $persistence && ! str_starts_with($path, 'app/Integrations/')) {
            $findings[] = $this->finding('AC-ROOT-BUSINESS-PERSISTENCE', 'root_composition', 'ERROR', 'application', $path, 'Root persistence references business models (' . implode(', ', array_unique($businessReferences)) . '); move the action to its owner or an explicit integration adapter.');
        }

        if ($path === 'bootstrap/providers.php') {
            $names = array_map(fn (Name $name): string => $name->toString(), $finder->findInstanceOf($nodes, Name::class));

            if (! in_array(ManifestLoader::class, $names, true) || ! in_array(ModuleRegistry::class, $names, true)) {
                $findings[] = $this->finding('AC-ROOT-CATALOGUE', 'root_composition', 'CRITICAL', 'application', $path, 'Root provider composition must resolve the canonical manifest loader and registry.');
            }
        }

        return $findings;
    }

    private function compatibilityAlias(array $nodes, string $path, string $source): bool
    {
        if (! preg_match('#^Modules/([^/]+)/app/(.+)\.php$#', $path, $match) || ! preg_match('/(?:Compatibility.*(?:until|remove in)|@deprecated.*?)\s+2\.0/i', $source)) {
            return false;
        }
        $expectedNamespace = rtrim('Modules\\' . $match[1] . '\\' . str_replace('/', '\\', dirname($match[2])), '\\.');
        $namespace = null;

        foreach ($nodes as $node) {
            if ($node instanceof Declare_ && $node->stmts === null) {
                continue;
            }

            if (! $node instanceof Namespace_ || $namespace !== null || $node->name?->toString() !== $expectedNamespace) {
                return false;
            }
            $namespace = $node;
        }
        $alias = null;

        foreach ($namespace->stmts ?? [] as $node) {
            if ($node instanceof Use_ || $node instanceof GroupUse || $node instanceof Nop) {
                continue;
            }

            if (! $node instanceof Expression || ! $node->expr instanceof FuncCall || $alias !== null) {
                return false;
            }
            $alias = $node->expr;
        }

        if (! $alias || ! $alias->name instanceof Name || $alias->name->toString() !== 'class_alias' || count($alias->args) !== 2) {
            return false;
        }
        $target = $alias->args[0]->value;
        $name = $alias->args[1]->value;

        return $target instanceof ClassConstFetch && $target->class instanceof Name && $target->name instanceof Identifier && $target->name->toString() === 'class'
            && $name instanceof Concat && $name->left instanceof Node\Scalar\MagicConst\Namespace_ && $name->right instanceof String_ && $name->right->value === '\\' . basename($match[2]);
    }

    private function module(string $path): string
    {
        return preg_match('#^Modules/([^/]+)/#', $path, $m) ? strtolower($m[1]) : 'application';
    }

    private function finding(string $rule, string $category, string $severity, string $module, string $file, string $reason): array
    {
        return ComplianceReport::finding($rule, $category, $severity, $module, $file, $reason);
    }
}
