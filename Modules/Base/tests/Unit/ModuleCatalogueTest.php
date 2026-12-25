<?php

declare(strict_types=1);

namespace Modules\Base\Tests\Unit;

use InvalidArgumentException;
use LogicException;
use Modules\Base\Modules\ConfigurationDefinition;
use Modules\Base\Modules\DocumentationDefinition;
use Modules\Base\Modules\ManifestLoader;
use Modules\Base\Modules\ModuleDefinition;
use Modules\Base\Modules\ModuleRegistry;
use Modules\Base\Modules\SurfaceDefinition;
use Modules\Base\Modules\WidgetDefinition;
use PHPUnit\Framework\TestCase;

class ModuleCatalogueTest extends TestCase
{
    public function test_all_registered_modules_and_existing_commercial_keys_are_canonical(): void
    {
        $root = dirname(__DIR__, 4);
        $loader = new ManifestLoader($root . '/Modules');
        $registry = $loader->load();
        self::assertCount(21, $registry->all());
        self::assertCount(14, $registry->commercial());
        self::assertSame('motor', $registry->get('inmotor')->key);
        self::assertSame('InMotor', $registry->get('motor')->moduleName);
        self::assertNotContains('base', array_keys($registry->options()));
        self::assertContains('portal', $loader->enabled($root . '/modules_statuses.json', $registry));
        self::assertSame([
            'iam',
            'incore',
            'crm',
        ], $registry->resolve(['crm']));
        self::assertSame([
            'base',
            'filament',
            'tenant',
            'iam',
            'incore',
            'crm',
        ], $registry->installationOrder(['crm']));
    }

    public function test_separate_developer_manifest_preserves_legacy_metadata_and_rejects_duplicate_registration(): void
    {
        $root = sys_get_temp_dir() . '/insure360-doc-manifest-' . bin2hex(random_bytes(8));
        mkdir($root . '/Fixture/docs', 0775, true);
        $modulePath = $root . '/Fixture/module.json';
        $documentationPath = $root . '/Fixture/docs/developer-manifest.json';
        $manifest = [
            'name' => 'Fixture',
            'key' => 'fixture',
            'version' => '1.0.0',
            'type' => 'business',
            'requires' => [],
            'optional' => [],
            'conflicts' => [],
            'provides' => [],
            'contexts' => ['central'],
            'commercial' => false,
        ];
        $pages = [[
            'key' => 'fixture-overview',
            'source' => 'resources/docs/kt/fixture.md',
            'title' => 'Fixture overview',
        ]];

        try {
            file_put_contents($modulePath, json_encode($manifest, JSON_THROW_ON_ERROR));
            file_put_contents($documentationPath, json_encode(['schema_version' => 1, 'pages' => $pages], JSON_THROW_ON_ERROR));
            $separate = (new ManifestLoader($root))->load()->get('fixture')->documentation;
            self::assertCount(1, $separate);
            self::assertSame($pages[0]['source'], $separate[0]->source);
            self::assertSame('internal', $separate[0]->audience);
            unlink($documentationPath);
            $manifest['documentation'] = $pages;
            file_put_contents($modulePath, json_encode($manifest, JSON_THROW_ON_ERROR));
            self::assertEquals($separate, (new ManifestLoader($root))->load()->get('fixture')->documentation);
            file_put_contents($documentationPath, json_encode(['schema_version' => 1, 'pages' => $pages], JSON_THROW_ON_ERROR));
            $this->expectException(LogicException::class);
            $this->expectExceptionMessage('Duplicate documentation registration');
            (new ManifestLoader($root))->load();
        } finally {
            foreach ([$modulePath, $documentationPath] as $path) {
                if (is_file($path)) {
                    unlink($path);
                }
            }
            rmdir($root . '/Fixture/docs');
            rmdir($root . '/Fixture');
            rmdir($root);
        }
    }

    public function test_duplicate_alias_registration_is_atomic(): void
    {
        $registry = new ModuleRegistry;
        $registry->register(new ModuleDefinition('alpha', 'Alpha', aliases: ['old_alpha']));

        try {
            $registry->register(new ModuleDefinition('beta', 'Beta', aliases: ['old_alpha']));
            self::fail('Expected duplicate alias rejection.');
        } catch (LogicException) {
            self::assertSame(['alpha'], array_keys($registry->all()));
            self::assertSame('alpha', $registry->get('old_alpha')->key);
        }
    }

    public function test_missing_dependency_is_rejected_even_in_a_disabled_module(): void
    {
        $registry = new ModuleRegistry;
        $registry->register(new ModuleDefinition('unused', 'Unused', requires: ['missing']));
        $this->expectException(InvalidArgumentException::class);
        $registry->validateEnabled([]);
    }

    public function test_repeated_status_validation_is_invalidated_by_catalogue_changes(): void
    {
        $registry = new ModuleRegistry;
        $registry->register(new ModuleDefinition('base', 'Base'));
        $registry->validateEnabled(['base']);
        $registry->validateEnabled(['base']);

        $registry->register(new ModuleDefinition('child', 'Child', requires: ['missing']));

        $this->expectException(InvalidArgumentException::class);
        $registry->validateEnabled(['base']);
    }

    public function test_complete_graph_cannot_hide_cycles_in_disabled_modules(): void
    {
        $registry = new ModuleRegistry;
        $registry->register(new ModuleDefinition('one', 'One', requires: ['two']));
        $registry->register(new ModuleDefinition('two', 'Two', requires: ['one']));
        $this->expectException(LogicException::class);
        $registry->validateEnabled([]);
    }

    public function test_optional_missing_dependency_is_allowed_and_conflicts_are_checked(): void
    {
        $registry = new ModuleRegistry;
        $registry->register(new ModuleDefinition('one', 'One', optional: ['absent'], conflicts: ['two']));
        $registry->register(new ModuleDefinition('two', 'Two'));
        $registry->validateEnabled(['one']);
        $this->expectException(LogicException::class);
        $registry->validateEnabled([
            'one',
            'two',
        ]);
    }

    public function test_disable_requires_an_explicit_cascade_and_orders_dependents_first(): void
    {
        $registry = new ModuleRegistry;
        $registry->register(new ModuleDefinition('base', 'Base'));
        $registry->register(new ModuleDefinition('child', 'Child', requires: ['base']));
        $registry->register(new ModuleDefinition('leaf', 'Leaf', requires: ['child']));
        self::assertSame([
            'leaf',
            'child',
            'base',
        ], $registry->disablePlan('base', [
            'leaf',
            'child',
            'base',
        ], true));
        $this->expectException(LogicException::class);
        $registry->disablePlan('base', [
            'leaf',
            'child',
            'base',
        ]);
    }

    public function test_context_incompatibility_is_rejected(): void
    {
        $registry = new ModuleRegistry;
        $registry->register(new ModuleDefinition('central', 'Central', contexts: ['central']));
        $registry->register(new ModuleDefinition('tenant', 'Tenant', requires: ['central'], contexts: ['tenant']));
        $this->expectException(LogicException::class);
        $registry->validate();
    }

    public function test_owner_registration_enriches_one_definition_and_preserves_neutral_metadata(): void
    {
        $registry = new ModuleRegistry;
        $doc = new DocumentationDefinition('one-overview', 'Modules/One/docs/overview.md', 'Overview');
        $config = new ConfigurationDefinition('one.enabled', 'one', 'bool', false);
        $widget = new WidgetDefinition('one_health', 'Health', 'one.health', ['view_one_health'], ['central']);
        $surface = new SurfaceDefinition('one_status', 'command', ['central']);
        $registry->register(new ModuleDefinition('one', 'One', moduleName: 'One', documentation: [$doc], configuration: [$config], widgets: [$widget], surfaces: [$surface]));
        $registry->contribute(new ModuleDefinition('one', 'One feature', permissions: ['view_one'], migrationPaths: ['/disposable/one']));
        self::assertCount(1, $registry->all());
        self::assertSame($widget, $registry->get('one')->widgets[0]);
        self::assertSame(['view_one'], $registry->permissions(['one']));
        $this->expectException(LogicException::class);
        $registry->contribute(new ModuleDefinition('one', 'Duplicate'));
    }

    public function test_metadata_uses_the_shared_typed_codec(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new ConfigurationDefinition('one.enabled', 'one', 'bool', 'false');
    }

    public function test_duplicate_documentation_targets_fail(): void
    {
        $registry = new ModuleRegistry;
        $doc = new DocumentationDefinition('overview', 'Modules/One/docs/overview.md', 'Overview');
        $registry->register(new ModuleDefinition('one', 'One', documentation: [$doc]));
        $registry->register(new ModuleDefinition('two', 'Two', documentation: [$doc]));
        $this->expectException(LogicException::class);
        $registry->validate();
    }

    public function test_widgets_cannot_declare_unprotected_surfaces(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new WidgetDefinition('health', 'Health', 'health.query', [], ['central']);
    }
}
