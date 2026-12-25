<?php

declare(strict_types=1);

namespace Modules\Developer\Tests\Unit;

use PhpParser\Node;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\GroupUse;
use PhpParser\Node\Stmt\Use_;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\NameResolver;
use PhpParser\NodeVisitorAbstract;
use PhpParser\ParserFactory;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class InfrastructureArchitectureTest extends TestCase
{
    public function test_module_manifests_use_one_grouped_surface_schema(): void
    {
        $root = dirname(__DIR__, 4);
        $modules = glob($root . '/Modules/*/module.json') ?: [];
        self::assertCount(21, $modules);

        foreach ($modules as $path) {
            $manifest = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
            self::assertArrayNotHasKey('widgets', $manifest, $path);
            self::assertArrayNotHasKey('permissions', $manifest, $path);
            self::assertArrayNotHasKey('shield', $manifest, $path);
            self::assertArrayHasKey('custom_permissions', $manifest, $path);
            self::assertSame(['resources', 'pages', 'widgets', 'other'], array_keys($manifest['surfaces']), $path);
            self::assertFalse(is_file(dirname($path) . '/config/shield-permissions.php'), $path);
            $keys = [];
            $classes = [];

            foreach ($manifest['surfaces'] as $kind => $surfaces) {
                self::assertSame(array_values($surfaces), $surfaces, $path . ':' . $kind);

                foreach ($surfaces as $surface) {
                    self::assertArrayHasKey('key', $surface);
                    self::assertArrayNotHasKey($surface['key'], $keys, $path);
                    $keys[$surface['key']] = true;
                    self::assertArrayHasKey('class', $surface);

                    if ($kind !== 'other' && $surface['class'] !== null) {
                        self::assertIsString($surface['class']);
                        self::assertArrayNotHasKey($surface['class'], $classes, $path);
                        $classes[$surface['class']] = true;
                    }
                }
            }
        }
    }

    public function test_infrastructure_dependency_direction(): void
    {
        $root = dirname(__DIR__, 4);
        $violations = [];
        $businessAliases = [];

        foreach (glob($root . '/Modules/*/module.json') as $manifest) {
            $module = json_decode(file_get_contents($manifest), true);

            if (! in_array($module['name'], [
                'Base',
                'Filament',
                'Tenant',
            ], true)) {
                $businessAliases[] = preg_quote($module['alias'], '/');
            }
        }
        $allowed = [
            'Base' => ['Base'],
            'Filament' => [
                'Base',
                'Filament',
            ],
            'Tenant' => [
                'Base',
                'Filament',
                'Tenant',
            ],
        ];
        // Public policy contracts and metadata-only diagnostics are shared boundaries.
        // Concrete business models and services remain forbidden below their owners.
        $contractReferences = [
            'Filament' => [
                'Modules\IAM\Authorization\AbstractShieldResourcePolicy',
                'Modules\IAM\Authorization\Concerns\ShieldCrudAbilities',
                'Modules\Tenant\Exceptions\ModuleUnavailable',
                'Modules\Security\Diagnostics\AccessDenialLogger',
            ],
            'Tenant' => [
                'Modules\IAM\Authorization\AbstractShieldResourcePolicy',
                'Modules\IAM\Authorization\Concerns\CentralShieldCrudAbilities',
                'Modules\Security\Diagnostics\AccessDenialLogger',
                'Modules\Security\Contracts\RequestTenantScope',
                'Modules\Payment\Contracts\PurposeOutcomeHandler',
                'Modules\Payment\Enums\PaymentPurpose',
                'Modules\Payment\Contracts\ProviderTransport',
                'Modules\Comms\Contracts\EmailTransport',
                'Modules\Security\Contracts\ImpersonationGateway',
                'Modules\Security\Contracts\MalwareScanner',
                'Modules\Security\Contracts\UploadValidator',
                'Modules\IAM\Contracts\ExternalGrantPolicy',
                'Modules\Comms\Settings\EmailSettings',
            ],
        ];

        foreach ($allowed as $owner => $targets) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/Modules/' . $owner)) as $file) {
                if (! $file->isFile() || ! preg_match('/\.(php|js|css)$/', $file->getFilename()) || str_contains($file->getPathname(), '/tests/')) {
                    continue;
                }
                $raw = file_get_contents($file->getPathname());
                $source = str_replace('\\\\', '\\', $raw);

                foreach ($this->classReferences($raw) as $reference) {
                    if (str_starts_with($reference, 'App\\')) {
                        $violations[] = $file->getPathname() . ' -> application class';
                    }

                    if (preg_match('/^Modules\\\\([A-Za-z]+)(?:\\\\|$)/', $reference, $match) && ! in_array($match[1], $targets, true) && ! in_array($reference, $contractReferences[$owner] ?? [], true)) {
                        $violations[] = $file->getPathname() . ' -> ' . $match[1];
                    }

                    if ($owner === 'Base' && ($reference === 'Filament' || str_starts_with($reference, 'Filament\\'))) {
                        $violations[] = $file->getPathname() . ' -> Filament package';
                    }
                }

                if ($owner === 'Base' && preg_match('/(?:use\s+|\\\\)Filament\\\\/', $source)) {
                    $violations[] = $file->getPathname() . ' -> Filament package';
                }

                if ($owner === 'Base' && str_contains($source, 'Stancl\Tenancy\\')) {
                    $violations[] = $file->getPathname() . ' -> tenancy package';
                }

                if (preg_match('/\b(?:' . implode('|', $businessAliases) . ')::/', $source)) {
                    $violations[] = $file->getPathname() . ' -> business translation/view namespace';
                }
            }
        }
        self::assertSame([], array_values(array_unique($violations)), implode("\n", $violations));
    }

    public function test_grouped_imports_and_namespace_aliases_are_resolved(): void
    {
        $references = $this->classReferences('<?php use Modules\{CRM\Models\Lead as Sale, Base\Models\Country}; use Filament as UI; use App\{Models\Central\Tenant as Client}; return [Sale::class, UI\Forms\Components\TextInput::class, Client::class];');
        self::assertContains('Modules\CRM\Models\Lead', $references);
        self::assertContains('App\Models\Central\Tenant', $references);
        self::assertContains('Modules\CRM\Models\Lead', $this->classReferences('<?php $model = "Modules\\CRM\\Models\\Lead"; $model::create([]);'));
        self::assertContains('Filament\Forms\Components\TextInput', $references);
    }

    public function test_type_only_imports_do_not_become_executable_dependencies(): void
    {
        $typeOnly = '<?php use Modules\\InMotor\\Models\\MotorPolicy; /** @var MotorPolicy $policy */';
        self::assertNotContains('Modules\\InMotor\\Models\\MotorPolicy', $this->classReferences($typeOnly));
        self::assertContains('Modules\\InMotor\\Models\\MotorPolicy', $this->classReferences($typeOnly . ' new MotorPolicy;'));
    }

    public function test_timeline_delegates_map_implementation(): void
    {
        $root = dirname(__DIR__, 4);
        $timeline = file_get_contents($root . '/Modules/CRM/resources/views/filament/infolists/response-timeline.blade.php');
        self::assertStringNotContainsString('L.map(', $timeline);
        self::assertStringNotContainsString('L.marker(', $timeline);
        self::assertStringNotContainsString('L.tileLayer(', $timeline);
        self::assertStringContainsString('filament-infrastructure-location-map', $timeline);
    }

    public function test_accounting_and_insurance_core_resolve_downstream_models_through_registration(): void
    {
        $root = dirname(__DIR__, 4);
        $forbidden = [
            'Acct' => [
                'InCore',
                'InMotor',
                'InHealth',
                'InLife',
                'InSME',
                'CRM',
                'HRM',
            ],
            'InCore' => [
                'InMotor',
                'InHealth',
                'InLife',
                'InSME',
            ],
        ];
        $violations = [];

        foreach ($forbidden as $owner => $targets) {
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/Modules/' . $owner . '/app')) as $file) {
                if (! $file->isFile() || $file->getExtension() !== 'php') {
                    continue;
                }

                foreach ($this->classReferences(file_get_contents($file->getPathname())) as $reference) {
                    if (preg_match('/^Modules\\\\([A-Za-z]+)(?:\\\\|$)/', $reference, $match) && in_array($match[1], $targets, true)) {
                        $violations[] = $file->getPathname() . ' -> ' . $reference;
                    }
                }
            }
        }
        self::assertSame([], $violations);
    }

    private function classReferences(string $source): array
    {
        $nodes = (new ParserFactory)
            ->createForNewestSupportedVersion()
            ->parse($source) ?? [];
        $traverser = new NodeTraverser;
        $traverser->addVisitor(new NameResolver);
        $nodes = $traverser->traverse($nodes);

        $imports = new NodeTraverser;
        $imports->addVisitor(new class extends NodeVisitorAbstract
        {
            public function enterNode(Node $node): ?int
            {
                return $node instanceof Use_ || $node instanceof GroupUse
                    ? NodeTraverser::REMOVE_NODE
                    : null;
            }
        });
        $nodes = $imports->traverse($nodes);
        $finder = new NodeFinder;
        $references = [];

        foreach ($finder->findInstanceOf($nodes, Name::class) as $name) {
            $references[] = ltrim($name->toString(), '\\');
        }

        foreach ($finder->findInstanceOf($nodes, GroupUse::class) as $group) {
            foreach ($group->uses as $use) {
                $references[] = $group->prefix->toString() . '\\' . $use->name->toString();
            }
        }

        foreach ($finder->findInstanceOf($nodes, String_::class) as $literal) {
            if (preg_match('/^Modules\\\\[A-Za-z][A-Za-z0-9_\\\\]*$/D', ltrim($literal->value, '\\'))) {
                $references[] = ltrim($literal->value, '\\');
            }
        }

        return array_unique($references);
    }
}
