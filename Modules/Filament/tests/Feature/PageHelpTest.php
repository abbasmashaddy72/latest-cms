<?php

namespace Modules\Filament\Tests\Feature;

use Backstage\Mails\Resources\MailResource\Widgets\MailStatsWidget;
use Filament\Facades\Filament;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Artisan;
use Jeffgreco13\FilamentBreezy\Pages\MyProfilePage;
use Livewire\Livewire;
use Modules\Base\Models\City;
use Modules\Base\Tests\Concerns\CommercialFixtures;
use Modules\CMS\Filament\Resources\PageResource;
use Modules\Filament\Central\Resources\CityResource\Pages\ManageCities;
use Modules\Filament\Help\PageHelpRegistry;
use Modules\HRM\Filament\Resources\AttendanceResource;
use Modules\IAM\Models\CentralUser;
use Modules\Tenant\Filament\Central\Pages\ModuleManagement;
use Modules\Tenant\Filament\Central\Resources\ModuleResource;
use Modules\Tenant\Filament\Central\Resources\ModuleResource\Pages\ManageModules;
use Modules\Tenant\Filament\Central\Widgets\TenantDetail;
use Modules\Tenant\Models\Module;
use Spatie\Permission\Models\Permission;
use Tests\Support\TestRecordSeeder;
use Tests\TestCase;

class PageHelpTest extends TestCase
{
    use CommercialFixtures;

    public function test_city_date_filter_preserves_help_and_filters_existing_records(): void
    {
        $actor = TestRecordSeeder::create(CentralUser::class, []);
        $actor->givePermissionTo(Permission::findOrCreate('view_any_central::city', 'web'));
        $this->actingAs($actor, 'web');
        Filament::setCurrentPanel(Filament::getPanel('central'));
        $recent = TestRecordSeeder::create(City::class, ['created_at' => '2026-10-24 12:00:00']);
        $old = TestRecordSeeder::create(City::class, ['created_at' => '2025-01-01 12:00:00']);

        try {
            Livewire::test(ManageCities::class)
                ->assertSuccessful()
                ->filterTable('created_at', ['created_at' => '24/10/2026 - 25/10/2026'])
                ->assertCanSeeTableRecords([$recent])
                ->assertCanNotSeeTableRecords([$old])
                ->assertSee('How to use this page: Cities');
        } finally {
            Filament::setCurrentPanel(null);
        }
    }

    public function test_module_page_shows_operational_help_and_registered_records(): void
    {
        $admin = TestRecordSeeder::create(CentralUser::class, []);
        $admin->givePermissionTo(Permission::firstOrCreate([
            'name' => 'view_any_module',
            'guard_name' => 'web',
        ]));
        $this->actingAs($admin, 'web');
        $module = Module::create([
            'module_code' => 'crm',
            'slug' => 'crm',
            'title' => ['en' => 'CRM'],
            'panel_id' => 'crm',
            'is_active' => true,
        ]);
        Filament::setCurrentPanel(Filament::getPanel('central'));

        try {
            Livewire::test(ManageModules::class)
                ->assertSuccessful()
                ->assertCanSeeTableRecords([$module])
                ->assertSee('How to use this page')
                ->assertSee('How access works');
        } finally {
            Filament::setCurrentPanel(null);
        }
    }

    public function test_module_management_page_renders_global_help_without_a_resource_mapping(): void
    {
        $actor = TestRecordSeeder::create(CentralUser::class, []);

        foreach (['view_any_module', 'page_ModuleManagement'] as $permission) {
            $actor->givePermissionTo(Permission::findOrCreate($permission, 'web'));
        }
        $this->actingAs($actor, 'web');
        Filament::setCurrentPanel(Filament::getPanel('central'));

        try {
            Livewire::test(ModuleManagement::class)
                ->assertSuccessful()
                ->assertSeeHtml('data-ux-help')
                ->assertSee('How to use this page: Module Management')
                ->assertSee('Exploring the catalogue')
                ->assertDontSee('Changing availability')
                ->assertDontSee('Developer KT');
        } finally {
            Filament::setCurrentPanel(null);
        }
    }

    public function test_help_resolves_resource_scope_and_strips_raw_html_and_unsafe_links(): void
    {
        $actor = TestRecordSeeder::create(CentralUser::class, []);
        $actor->givePermissionTo(Permission::findOrCreate('view_any_module', 'web'));
        $this->actingAs($actor, 'web');
        Filament::setCurrentPanel(Filament::getPanel('central'));
        $root = storage_path('test-reports/page-help-' . bin2hex(random_bytes(6)));
        mkdir($root . '/Tenant/docs/ux', 0775, true);
        file_put_contents($root . '/Tenant/docs/ux/topic.md', "# Safe help\n\n## Overview\nSafe help\n\n<script>alert(1)</script>\n\n[Unsafe](javascript:alert(1))");
        file_put_contents($root . '/Tenant/docs/ux/manifest.json', json_encode([
            'schema_version' => 1,
            'topics' => [[
                'id' => 'modules',
                'class' => ModuleResource::class,
                'panels' => ['central'],
                'md' => 'topic.md',
                'title' => 'Modules',
                'operations' => [],
                'review' => ['status' => 'approved', 'sources' => ['test fixture']],
            ]],
        ], JSON_THROW_ON_ERROR));

        try {
            $help = (new PageHelpRegistry($root))->forScopes([ManageModules::class, ModuleResource::class]);
            self::assertSame('Modules', $help['title']);
            self::assertStringContainsString('Safe help', (string) $help['html']);
            self::assertStringNotContainsString('<script>', (string) $help['html']);
            self::assertStringNotContainsString('href="javascript:', (string) $help['html']);
            self::assertNull((new PageHelpRegistry($root))->forScopes(['UnregisteredPage']));
        } finally {
            (new Filesystem)->deleteDirectory($root);
            Filament::setCurrentPanel(null);
        }
    }

    public function test_profile_renders_native_page_header_and_contextual_help(): void
    {
        $actor = TestRecordSeeder::create(CentralUser::class, []);
        $this->actingAs($actor, 'web');
        Filament::setCurrentPanel(Filament::getPanel('central'));

        try {
            Livewire::test(MyProfilePage::class)
                ->assertSuccessful()
                ->assertSeeHtml('data-ux-help')
                ->assertSee('My profile and account security')
                ->assertDontSee('Developer KT');
        } finally {
            Filament::setCurrentPanel(null);
        }
    }

    public function test_inventory_includes_standalone_pages_custom_operations_and_embedded_widgets(): void
    {
        $exitCode = Artisan::call('help:inventory', ['--json' => true, '--strict' => true]);
        $output = Artisan::output();
        self::assertSame(0, $exitCode, $output);
        $inventory = json_decode($output, true, 512, JSON_THROW_ON_ERROR);
        self::assertSame([], $inventory['errors']);
        $management = collect($inventory['surfaces'])->first(fn (array $row): bool => $row['panel'] === 'central' && $row['class'] === ModuleManagement::class);
        self::assertSame('approved', $management['status']);
        $widget = collect($inventory['surfaces'])->first(fn (array $row): bool => $row['panel'] === 'central' && $row['class'] === TenantDetail::class);
        self::assertSame('approved', $widget['status']);
        self::assertContains('declared-module-component', $widget['origin']);
        $mailWidget = collect($inventory['surfaces'])->first(fn (array $row): bool => $row['panel'] === 'central' && $row['class'] === MailStatsWidget::class);
        self::assertSame('approved', $mailWidget['status']);
        self::assertContains('reviewed-widget-context', $mailWidget['origin']);
        $history = collect($inventory['routes'])->first(fn (array $route): bool => $route['name'] === 'filament.insure360.resources.attendances.history');
        self::assertSame('history', $history['operation']);
        self::assertSame(AttendanceResource::class, $history['topic_class']);
    }

    public function test_module_pages_resolve_their_own_workflow_guides(): void
    {
        $actor = TestRecordSeeder::create(CentralUser::class, []);
        $actor->givePermissionTo(Permission::findOrCreate('view_any_page', 'web'));
        $this->actingAs($actor, 'web');
        Filament::setCurrentPanel(Filament::getPanel('cms'));
        $registry = app(PageHelpRegistry::class);
        $help = $registry->forScopes([PageResource::class]);
        self::assertSame('Website pages', $help['title']);
        self::assertStringContainsString('central and tenant websites', (string) $help['html']);
        self::assertStringContainsString('Drafts require authorized preview', (string) $help['html']);
        self::assertNull($registry->forScopes(['Modules\CMS\Filament\../../private']));
        Filament::setCurrentPanel(null);
    }
}
