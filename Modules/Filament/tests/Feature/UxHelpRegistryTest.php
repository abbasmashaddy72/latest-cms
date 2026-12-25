<?php

declare(strict_types=1);

namespace Modules\Filament\Tests\Feature;

use Filament\Facades\Filament;
use Filament\Panel;
use Filament\Resources\Pages\CreateRecord;
use Filament\Widgets\Widget;
use Illuminate\Filesystem\Filesystem;
use InvalidArgumentException;
use Livewire\Livewire;
use Mockery;
use Modules\AI\Filament\Central\Resources\AiCreditPlanResource;
use Modules\API\Filament\Central\Pages\Coverage;
use Modules\Base\Contracts\ModuleAccess;
use Modules\Base\DTOs\AccessDecision;
use Modules\Base\Tests\Concerns\CommercialFixtures;
use Modules\CMS\Filament\Resources\PageResource\Pages\CreatePage;
use Modules\CMS\Filament\Resources\PageResource\Pages\EditPage;
use Modules\CMS\Filament\Resources\PageResource\Pages\ViewPage;
use Modules\Filament\Help\PageHelpRegistry;
use Modules\IAM\Models\CentralUser;
use Modules\InMotor\Filament\Resources\MotorPolicyResource\Pages\ManageAIPolicyImports;
use Modules\InMotor\Filament\Resources\MotorPolicyResource\Pages\ReviewAIPolicyImport;
use Modules\Tenant\Filament\Central\Resources\ModuleResource;
use Modules\Tenant\Filament\Central\Resources\ModuleResource\Pages\ManageModules;
use Spatie\Permission\Models\Permission;
use Tests\Support\TestRecordSeeder;
use Tests\TestCase;

class UxHelpRegistryTest extends TestCase
{
    use CommercialFixtures {
        setUp as private initializeCommercialFixtureDatabase;
    }

    private string $root;

    protected function setUp(): void
    {
        $this->initializeCommercialFixtureDatabase();
        $this->root = storage_path('test-reports/ux-help-fixtures/' . bin2hex(random_bytes(6)));
        mkdir($this->root . '/Tenant/docs/ux', 0775, true);
        Filament::setCurrentPanel(Filament::getPanel('central'));
    }

    protected function tearDown(): void
    {
        Filament::setCurrentPanel(null);
        (new Filesystem)->deleteDirectory($this->root);
        parent::tearDown();
    }

    public function test_project_ai_and_api_guides_follow_current_resources_panels_and_permissions(): void
    {
        $actor = TestRecordSeeder::create(CentralUser::class);
        foreach (['view_api', 'view_any_central::ai::credit::plan'] as $permission) {
            $actor->givePermissionTo(Permission::findOrCreate($permission, 'web'));
        }
        $this->actingAs($actor, 'web');
        $registry = new PageHelpRegistry;
        $coverage = $registry->forScopes([Coverage::class]);
        self::assertNotNull($coverage);
        self::assertStringContainsString('Quick &amp; Saved Filters', (string) $coverage['html']);
        $plans = $registry->forScopes([AiCreditPlanResource::class]);
        self::assertNotNull($plans);
        self::assertSame('Credit Plans', $plans['title']);
        self::assertStringNotContainsString('Supply Name', (string) $plans['html']);
        $actor->givePermissionTo(Permission::findOrCreate('create_central::ai::credit::plan', 'web'));
        $plans = $registry->forScopes([AiCreditPlanResource::class]);
        self::assertStringContainsString('Supply Name', (string) $plans['html']);
        $actor->revokePermissionTo('view_api');
        self::assertNull($registry->forScopes([Coverage::class]));
        Filament::setCurrentPanel(Filament::getPanel('insure360'));
        self::assertNull($registry->forScopes([AiCreditPlanResource::class]));
    }

    public function test_new_manifest_entry_resolves_crud_scope_without_ui_registration_and_never_falls_back_to_developer_docs(): void
    {
        $this->authenticate();
        $this->topic();
        $registry = new PageHelpRegistry($this->root);
        $help = $registry->forScopes([ManageModules::class]);

        self::assertSame('Modules', $help['title']);
        self::assertSame('list', $help['operation']);
        self::assertStringContainsString('List approved records', (string) $help['html']);
        self::assertStringNotContainsString('Private edit instructions', (string) $help['html']);
        self::assertStringEndsWith('-listing', $help['active']);
        self::assertNull($registry->forScopes(['Modules\\Tenant\\Filament\\Central\\Pages\\UnmappedPage']));
    }

    public function test_guest_wrong_panel_unapproved_topic_and_revoked_permission_do_not_resolve_help(): void
    {
        $this->topic();
        $registry = new PageHelpRegistry($this->root);
        self::assertNull($registry->forScopes([ModuleResource::class]));
        $actor = $this->authenticate();
        self::assertNotNull($registry->forScopes([ModuleResource::class]));
        Filament::setCurrentPanel(Filament::getPanel('cms'));
        self::assertNull($registry->forScopes([ModuleResource::class]));
        Filament::setCurrentPanel(Filament::getPanel('central'));
        $this->topic(['review' => ['status' => 'pending']]);
        self::assertNull($registry->forScopes([ModuleResource::class]));
        $this->topic();
        $actor->revokePermissionTo('view_any_module');
        self::assertNull($registry->forScopes([ModuleResource::class]));
    }

    public function test_markdown_strips_raw_html_unsafe_links_remote_media_and_developer_links(): void
    {
        $this->authenticate();
        $this->topic();
        file_put_contents($this->root . '/Tenant/docs/ux/topic.md', "# Modules\n\n## Overview\n<script>alert(1)</script>\n\n[Unsafe](javascript:alert(1)) [Developer](/docs/1.0/architecture) [Remote](https://example.com)\n\n![Remote](https://example.com/private.png)\n\n## Listing\nList approved records\n");
        $help = (new PageHelpRegistry($this->root))->forScopes([ManageModules::class]);
        $html = (string) $help['html'];

        self::assertStringNotContainsString('<script>', $html);
        self::assertStringNotContainsString('href=', $html);
        self::assertStringNotContainsString('<img', $html);
        self::assertStringNotContainsString('/docs/1.0/', $html);
    }

    public function test_only_explicitly_approved_local_images_render_and_pending_images_remain_empty(): void
    {
        $this->authenticate();
        $this->topic(['images' => ['assets/fixture.png']]);
        $directory = $this->root . '/Tenant/docs/ux';
        mkdir($directory . '/assets');
        file_put_contents($directory . '/assets/fixture.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aFYsAAAAASUVORK5CYII='));
        file_put_contents($directory . '/topic.md', "# Modules\n\n## Overview\n![Fixture](assets/fixture.png)\n\n## Listing\nList approved records\n");
        $manifest = json_decode(file_get_contents($directory . '/manifest.json'), true, 512, JSON_THROW_ON_ERROR);
        $manifest['images'] = [[
            'filename' => 'assets/fixture.png',
            'alt' => 'Fixture',
            'status' => 'pending-image',
        ]];
        file_put_contents($directory . '/manifest.json', json_encode($manifest, JSON_THROW_ON_ERROR));
        $registry = new PageHelpRegistry($this->root);
        self::assertStringNotContainsString('<img', (string) $registry->forScopes([ManageModules::class])['html']);
        $manifest['images'][0]['status'] = 'approved';
        file_put_contents($directory . '/manifest.json', json_encode($manifest, JSON_THROW_ON_ERROR));
        self::assertStringContainsString('src="data:image/png;base64,', (string) $registry->forScopes([ManageModules::class])['html']);
        self::assertStringNotContainsString($directory, (string) $registry->forScopes([ManageModules::class])['html']);
        $manifest['images'][0]['filename'] = 'assets/../../../../private.png';
        $manifest['topics'][0]['images'] = [$manifest['images'][0]['filename']];
        file_put_contents($directory . '/manifest.json', json_encode($manifest, JSON_THROW_ON_ERROR));
        $this->expectException(InvalidArgumentException::class);
        $registry->catalogue();
    }

    public function test_source_edits_and_manifest_deletions_are_visible_in_a_long_lived_registry(): void
    {
        $this->authenticate();
        $this->topic();
        $registry = new PageHelpRegistry($this->root);
        self::assertStringContainsString('List approved records', (string) $registry->forScopes([ManageModules::class])['html']);
        file_put_contents($this->root . '/Tenant/docs/ux/topic.md', "# Modules\n\n## Overview\nUpdated guidance\n\n## Listing\nChanged list guidance\n");
        self::assertStringContainsString('Changed list guidance', (string) $registry->forScopes([ManageModules::class])['html']);
        unlink($this->root . '/Tenant/docs/ux/manifest.json');
        self::assertNull($registry->forScopes([ManageModules::class]));
    }

    public function test_owner_availability_and_operation_entitlements_are_rechecked(): void
    {
        $this->authenticate();
        $this->topic(['class' => UxHelpFixtureWidget::class, 'operation_modules' => ['edit' => ['ai']]]);
        $state = (object) ['tenant' => true, 'ai' => false];
        $manager = Mockery::mock(ModuleAccess::class);
        $manager->shouldReceive('decide')->andReturnUsing(fn (string $module): AccessDecision => new AccessDecision(
            $module,
            ($state->{$module} ?? false) ? 'allowed' : 'unavailable',
            'test_availability',
        ));
        $this->app->instance(ModuleAccess::class, $manager);
        $registry = new PageHelpRegistry($this->root);
        self::assertStringNotContainsString('Private edit instructions', (string) $registry->forScopes([UxHelpFixtureWidget::class])['html']);
        $state->ai = true;
        self::assertStringContainsString('Private edit instructions', (string) $registry->forScopes([UxHelpFixtureWidget::class])['html']);
        $state->tenant = false;
        self::assertNull($registry->forScopes([UxHelpFixtureWidget::class]));
    }

    public function test_developer_paths_and_symlink_escape_are_rejected(): void
    {
        $root = realpath($this->root . '/Tenant/docs/ux');
        $registry = new PageHelpRegistry($this->root);

        foreach (['../../developer-kt.md', '/etc/passwd', 'https://example.com/topic.md', '../topic.md'] as $path) {
            try {
                $registry->source($root, $path);
                self::fail('Unsafe source accepted');
            } catch (InvalidArgumentException) {
                self::assertTrue(true);
            }
        }
        symlink(resource_path('docs/kt/shared/architecture.md'), $root . '/escape.md');
        $this->expectException(InvalidArgumentException::class);
        $registry->source($root, 'escape.md');
    }

    public function test_shared_widget_wrapper_adds_help_without_changing_widget_content_or_columns(): void
    {
        $this->authenticate();
        $this->topic(['class' => UxHelpFixtureWidget::class, 'operations' => []]);
        $this->app->instance(PageHelpRegistry::class, new PageHelpRegistry($this->root));
        file_put_contents($this->root . '/widget.blade.php', '<x-filament-widgets::widget><p>Original widget content</p></x-filament-widgets::widget>');
        $this->app['view']->addNamespace('ux-help-fixture', $this->root);

        Livewire::test(UxHelpFixtureWidget::class)
            ->assertSuccessful()
            ->assertSee('Original widget content')
            ->assertSee('Modules')
            ->assertSeeHtml('data-ux-help');
    }

    public function test_operation_sections_follow_explicit_permissions_without_caching_actor_decisions(): void
    {
        $actor = $this->authenticate();
        $this->topic(['operation_permissions' => ['edit' => ['update_module']]]);
        $registry = new PageHelpRegistry($this->root);
        self::assertStringNotContainsString('Private edit instructions', (string) $registry->forScopes([ManageModules::class])['html']);
        $actor->givePermissionTo(Permission::findOrCreate('update_module', 'web'));
        self::assertStringContainsString('Private edit instructions', (string) $registry->forScopes([ManageModules::class])['html']);
        $actor->revokePermissionTo('update_module');
        self::assertStringNotContainsString('Private edit instructions', (string) $registry->forScopes([ManageModules::class])['html']);
    }

    public function test_custom_resource_operations_and_standard_crud_use_registered_page_classes(): void
    {
        $registry = new PageHelpRegistry($this->root);
        self::assertSame('ai-import-review', $registry->operation([ReviewAIPolicyImport::class]));
        self::assertSame('ai-imports', $registry->operation([ManageAIPolicyImports::class]));
        self::assertSame('create', $registry->operation([CreatePage::class]));
        self::assertSame('view', $registry->operation([ViewPage::class]));
        self::assertSame('edit', $registry->operation([EditPage::class]));
    }

    public function test_shared_guide_owner_is_explicit_and_cannot_escape_ux_roots(): void
    {
        $this->authenticate();
        mkdir($this->root . '/InCore/docs/ux', 0775, true);
        file_put_contents($this->root . '/InCore/docs/ux/shared.md', "# Shared operational guide\n\n## Overview\nReviewed common calculation\n\n## Listing\nReviewed selection\n");
        $this->topic(['md' => 'shared.md', 'guide_module' => 'InCore']);
        $registry = new PageHelpRegistry($this->root);
        self::assertStringContainsString('Reviewed common calculation', (string) $registry->forScopes([ManageModules::class])['html']);
        $this->topic(['guide_module' => '../../Developer']);
        $this->expectException(InvalidArgumentException::class);
        $registry->catalogue();
    }

    public function test_registered_resource_wrapper_resolves_an_inherited_package_page_scope(): void
    {
        $this->authenticate();
        Filament::setCurrentPanel(Panel::make()
            ->id('central')
            ->resources([UxHelpFixtureResource::class]));
        $this->topic(['class' => UxHelpFixtureResource::class]);
        $help = (new PageHelpRegistry($this->root))->forScopes([ManageModules::class]);

        self::assertSame('Modules', $help['title']);
        self::assertStringContainsString('List approved records', (string) $help['html']);
    }

    public function test_active_create_context_does_not_expose_creation_instructions_without_native_create_access(): void
    {
        $this->authenticate();
        $this->topic([
            'operations' => ['list' => 'listing', 'create' => 'creating'],
            'operation_permissions' => ['create' => ['view_any_module']],
        ]);
        file_put_contents($this->root . '/Tenant/docs/ux/topic.md', "\n## Creating\nRestricted creation guidance\n", FILE_APPEND);
        $help = (new PageHelpRegistry($this->root))->forScopes([UxHelpFixtureCreatePage::class]);

        self::assertNotNull($help);
        self::assertStringNotContainsString('Restricted creation guidance', (string) $help['html']);
        self::assertStringEndsWith('-overview', $help['active']);
    }

    public function test_related_help_is_resolved_only_from_authorized_ux_topics_and_rechecks_permissions(): void
    {
        $actor = $this->authenticate();
        $this->topic(['related' => ['Tenant:related']]);
        $file = $this->root . '/Tenant/docs/ux/manifest.json';
        $manifest = json_decode(file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
        file_put_contents($this->root . '/Tenant/docs/ux/related.md', "# Related guide\n\n## Overview\nReviewed related instructions\n");
        $manifest['topics'][] = [
            'id' => 'related',
            'class' => UxHelpFixtureWidget::class,
            'panels' => ['central'],
            'md' => 'related.md',
            'title' => 'Related guide',
            'operations' => [],
            'permissions' => ['view_related_help_fixture'],
            'review' => ['status' => 'approved', 'sources' => ['test fixture']],
        ];
        file_put_contents($file, json_encode($manifest, JSON_THROW_ON_ERROR));
        $registry = new PageHelpRegistry($this->root);
        self::assertSame([], $registry->forScopes([ManageModules::class])['related']);
        $actor->givePermissionTo(Permission::findOrCreate('view_related_help_fixture', 'web'));
        $help = $registry->forScopes([ManageModules::class]);
        self::assertCount(1, $help['related']);
        self::assertStringContainsString('Reviewed related instructions', (string) $help['related'][0]['html']);
        self::assertStringContainsString($help['id'] . '-related-', (string) $help['related'][0]['html']);
        $actor->revokePermissionTo('view_related_help_fixture');
        self::assertSame([], $registry->forScopes([ManageModules::class])['related']);
    }

    private function authenticate(): CentralUser
    {
        $actor = TestRecordSeeder::create(CentralUser::class, []);
        $actor->givePermissionTo(Permission::findOrCreate('view_any_module', 'web'));
        $this->actingAs($actor, 'web');

        return $actor;
    }

    private function topic(array $overrides = []): void
    {
        $root = $this->root . '/Tenant/docs/ux/';
        file_put_contents($root . 'topic.md', "# Modules\n\n## Overview\nOverview guidance\n\n## Listing\nList approved records\n\n## Editing\nPrivate edit instructions\n");
        $topic = array_replace([
            'id' => 'modules',
            'class' => ModuleResource::class,
            'panels' => ['central'],
            'title' => 'Modules',
            'md' => 'topic.md',
            'operations' => ['list' => 'listing', 'edit' => 'editing'],
            'review' => ['status' => 'approved', 'sources' => ['test fixture']],
        ], $overrides);
        file_put_contents($root . 'manifest.json', json_encode(['schema_version' => 1, 'topics' => [$topic]], JSON_THROW_ON_ERROR));
    }
}

class UxHelpFixtureWidget extends Widget
{
    protected string $view = 'ux-help-fixture::widget';
}

class UxHelpFixtureResource extends ModuleResource {}

class UxHelpFixtureCreatePage extends CreateRecord
{
    protected static string $resource = ModuleResource::class;
}
