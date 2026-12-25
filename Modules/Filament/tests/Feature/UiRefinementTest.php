<?php

declare(strict_types=1);

namespace Modules\Filament\Tests\Feature;

use DOMDocument;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Exceptions\Renderer\Renderer;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Modules\Base\Models\SettingAsset;
use Modules\Comms\Filament\Pages\CommsSettings;
use Modules\Comms\Filament\Resources\DeliveryLogResource\Pages\ManageDeliveryLogs;
use Modules\Comms\Filament\Resources\TemplateResource\Pages\ListTemplates;
use Modules\Comms\Models\DeliveryLog;
use Modules\Comms\Models\Template;
use Modules\Comms\Services\ManualCampaignRegistry;
use Modules\Developer\Filament\Central\Pages\ArchitectureCompliance;
use Modules\Developer\Models\ComplianceRun;
use Modules\Developer\Services\ArchitectureAnalyzer;
use Modules\Filament\Panel\PanelMedia;
use Modules\Filament\Settings\SettingsRegistry;
use Modules\IAM\Models\CentralUser;
use Modules\Tenant\Filament\Central\Pages\PlatformSettings;
use Modules\Tenant\Filament\Pages\TenantSettings;
use Modules\Tenant\Services\ModuleStateManager;
use Modules\Tenant\Services\TenantContext;
use Modules\Tenant\Settings\BrandingSettings;
use PDOException;
use ReflectionClass;
use RuntimeException;
use Spatie\Permission\Models\Permission;
use Tests\Support\FilamentRuntimeTestCase;
use Tests\Support\TestRecordSeeder;

class UiRefinementTest extends FilamentRuntimeTestCase
{
    public function test_branding_dimensions_persist_and_invalid_sizing_is_rejected(): void
    {
        $this->enterPanel('central');
        $page = Livewire::test(PlatformSettings::class)
            ->assertSchemaComponentVisible('branding.logo_height')
            ->assertSchemaComponentHidden('branding.logo_width')
            ->set('data.branding.logo_sizing', 'contain')
            ->assertSchemaComponentVisible('branding.logo_height')
            ->assertSchemaComponentVisible('branding.logo_width')
            ->set('data.branding.logo_height', 4)
            ->set('data.branding.logo_width', 16)
            ->call('saveSection', 'branding')->assertHasNoFormErrors();

        $page->set('data.branding.logo_sizing', 'height')
            ->assertSchemaComponentVisible('branding.logo_height')
            ->assertSchemaComponentHidden('branding.logo_width')
            ->set('data.branding.logo_width', null)
            ->call('saveSection', 'branding')->assertHasNoFormErrors();
        self::assertSame(16.0, app(BrandingSettings::class)->logo_width);

        $page->set('data.branding.logo_sizing', 'width')
            ->assertSchemaComponentHidden('branding.logo_height')
            ->assertSchemaComponentVisible('branding.logo_width')
            ->set('data.branding.logo_height', null)
            ->call('saveSection', 'branding')->assertHasNoFormErrors();

        self::assertSame(4.0, app(BrandingSettings::class)->logo_height);
        self::assertSame(16.0, app(BrandingSettings::class)->logo_width);
        self::assertSame('width', app(BrandingSettings::class)->logo_sizing);
        $page->set('data.branding.logo_sizing', 'stretch')->call('saveSection', 'branding')->assertHasFormErrors();
        self::assertSame('width', app(BrandingSettings::class)->logo_sizing);
        self::assertNull(Filament::getPanel('central')->getGlobalSearchProvider());
        Storage::fake('public');
        $owner = SettingAsset::branding(true);
        $owner->addMedia(UploadedFile::fake()->image('ui-logo.png', 320, 80))->toMediaCollection('light_logo', 'public');
        $panel = Filament::getPanel('central');
        app(PanelMedia::class)->configure($panel, $owner, 4, 16, 'width');
        self::assertSame(asset('favicon.png'), $panel->getFavicon());
        self::assertSame('auto', $panel->getBrandLogoHeight());
        self::assertStringContainsString('width: 16rem', $panel->getBrandLogo()->toHtml());
        self::assertStringContainsString('height: auto', $panel->getBrandLogo()->toHtml());

        foreach (['height', 'width', 'contain'] as $mode) {
            $logo = view('filament-infrastructure::filament.brand-logo', [
                'url' => '/logo.png',
                'height' => 4,
                'width' => 16,
                'sizing' => $mode,
            ])->render();
            self::assertStringContainsString('object-fit: contain', $logo);
            self::assertStringContainsString('height: ' . ($mode === 'width' ? 'auto' : '4rem'), $logo);
            self::assertStringContainsString('width: ' . ($mode === 'height' ? 'auto' : '16rem'), $logo);
        }
    }

    public function test_manual_campaign_defaults_appear_only_in_the_correct_communications_context(): void
    {
        $this->enterPanel('central');
        self::assertArrayNotHasKey('send_sms_automation_dialog', app(ManualCampaignRegistry::class)->availableDefinitions());
        self::assertArrayNotHasKey('manual_campaigns', app(SettingsRegistry::class)->sections());
        Livewire::test(PlatformSettings::class)->assertDontSee('SubAgentReport');
        Livewire::test(CommsSettings::class)->assertDontSee('Manual Campaign Configurations');

        $this->enterPanel('insure360');
        self::assertArrayHasKey('send_sms_automation_dialog', app(ManualCampaignRegistry::class)->availableDefinitions());
        Livewire::test(CommsSettings::class)->assertSee('SubAgentReport');
        Livewire::test(TenantSettings::class)->assertDontSee('SubAgentReport');
    }

    public function test_delivery_status_tabs_filter_records_and_count_the_current_search(): void
    {
        $this->enterPanel('central');
        $records = [];

        foreach (['pending', 'completed', 'failed'] as $status) {
            $records[$status] = DeliveryLog::create([
                'type' => 'email',
                'recipients' => ['test@example.test'],
                'portal' => 'ui-tab-fixture',
                'status' => $status,
            ]);
        }
        $page = Livewire::test(ManageDeliveryLogs::class)->searchTable('ui-tab-fixture');
        $tabs = $page->instance()->getCachedTabs();
        self::assertSame(['All', 'Pending', 'Completed', 'Failed'], array_map(fn ($tab): string => $tab->getLabel(), array_values($tabs)));
        self::assertSame('3', $tabs['all']->getBadge());

        foreach (['pending', 'completed', 'failed'] as $status) {
            self::assertSame('1', $tabs[$status]->getBadge());
            $page->set('activeTab', $status)->assertCanSeeTableRecords([$records[$status]])
                ->assertCanNotSeeTableRecords(array_values(array_diff_key($records, [$status => true])));
        }
    }

    public function test_template_tabs_have_distinct_labels_and_counts_follow_search_and_trash_filters(): void
    {
        $this->enterPanel('central');
        $database = Template::create([
            'name' => 'UI tab database',
            'key' => 'ui-tab-database',
            'title' => ['en' => 'Database'],
            'providers' => ['database'],
        ]);
        $email = Template::create([
            'name' => 'UI tab email',
            'key' => 'ui-tab-email',
            'title' => ['en' => 'Email'],
            'providers' => ['mail'],
        ]);
        $both = Template::create([
            'name' => 'UI tab both',
            'key' => 'ui-tab-both',
            'title' => ['en' => 'Both'],
            'providers' => ['mail', 'database'],
        ]);
        $page = Livewire::test(ListTemplates::class)->call('loadTable')->searchTable('UI tab');
        $tabs = $page->instance()->getCachedTabs();
        self::assertSame('All', $tabs['all']->getLabel());
        self::assertSame('In-App', $tabs['notification']->getLabel());
        self::assertSame('Email', $tabs['email']->getLabel());
        self::assertSame('3', $tabs['all']->getBadge());
        self::assertSame('2', $tabs['notification']->getBadge());
        self::assertSame('2', $tabs['email']->getBadge());
        $page->set('activeTab', 'email')->assertCanSeeTableRecords([$email, $both])->assertCanNotSeeTableRecords([$database]);
        $email->delete();
        $page->filterTable('trashed', false)->assertCanSeeTableRecords([$email])->assertCanNotSeeTableRecords([$both]);
        self::assertSame('1', $page->instance()->getCachedTabs()['all']->getBadge());
        self::assertSame('1', $page->instance()->getCachedTabs()['email']->getBadge());
    }

    public function test_client_module_cards_keep_features_together_and_disable_unavailable_feature_actions(): void
    {
        $this->enterPanel('central');
        $tenant = $this->phaseTenant('ui-modules', ['comms']);
        $actor = auth('web')->user();
        $manager = app(ModuleStateManager::class);
        $review = $manager->preview($actor, $tenant, 'comms', 'disabled');
        $manager->change($actor, $tenant, 'comms', 'disabled', $review);
        $html = view('tenant::infolists.client-modules', ['client' => $tenant])->render();
        $document = new DOMDocument;
        @$document->loadHTML($html);
        $card = null;

        foreach ($document->getElementsByTagName('article') as $article) {
            if ($article->getAttribute('wire:key') === 'client-module-comms') {
                $card = $article;
            }
        }
        self::assertNotNull($card);
        self::assertSame(1, $card->getElementsByTagName('details')->length);
        self::assertStringContainsString('before changing its features', $card->textContent);
        $featureButtons = 0;

        foreach ($card->getElementsByTagName('button') as $button) {
            if (str_contains($button->getAttribute('wire:click'), 'toggle_feature')) {
                self::assertTrue($button->hasAttribute('disabled'));
                $featureButtons++;
            }
        }
        self::assertGreaterThan(0, $featureButtons);
    }

    public function test_failed_request_debug_controls_are_local_only(): void
    {
        try {
            app()->instance('env', 'local');
            $local = view('filament-infrastructure::components.request-feedback', ['panelZoomStorageKey' => 'ui-test'])->render();
            self::assertStringContainsString('Open error page', $local);
            self::assertStringContainsString('Copy error link', $local);
            self::assertStringContainsString('another tab', $local);
            app()->instance('env', 'production');
            $production = view('filament-infrastructure::components.request-feedback', ['panelZoomStorageKey' => 'ui-test'])->render();
            self::assertStringNotContainsString('<a id="insure360-request-error-debug"', $production);
            self::assertStringNotContainsString('Copy error link', $production);
            self::assertStringContainsString('Refresh page', $production);
            self::assertStringContainsString('Report this problem', $production);
        } finally {
            app()->instance('env', 'testing');
        }
    }

    public function test_local_error_links_reopen_on_central_only_and_require_authorized_original_central_user(): void
    {
        $this->enterPanel('central');
        $disk = Storage::fake('local_error_pages');
        config(['filesystems.disks.local_error_pages.root' => $disk->path('')]);
        $originalDebug = config('app.debug');

        try {
            app()->instance('env', 'local');
            config(['app.debug' => true]);
            $renderer = Renderer::class;
            $rendererSource = (new ReflectionClass($renderer))->getFileName();
            app('view')->addNamespace('laravel-exceptions-renderer', dirname($rendererSource, 3) . '/resources/exceptions/renderer');
            app()->bind($renderer);
            $this->withExceptionHandling();
            Route::middleware('web')
                ->get('/_ui-local-error', function (): void {
                    throw new RuntimeException('Saved original UI exception');
                });
            Livewire::flushState();
            $privateHeader = bin2hex(random_bytes(12));
            $privateQuery = bin2hex(random_bytes(12));
            $response = $this->withHeaders(['X-Livewire' => '1', 'X-Private-Diagnostic' => $privateHeader])->get('/_ui-local-error?token=' . $privateQuery);
            $response->assertStatus(500)->assertHeader('X-Local-Error-URL');
            $url = $response->headers->get('X-Local-Error-URL');
            self::assertSame($response->headers->get('X-Request-ID'), basename(parse_url($url, PHP_URL_PATH)));
            $this->flushHeaders();
            $saved = $this->get($url)->assertOk()->assertHeader('X-Original-Status', '500');
            $response->assertDontSee('Saved original UI exception')->assertDontSee('Local exception details');
            $saved->assertSee('Saved original UI exception')
                ->assertSee(RuntimeException::class)
                ->assertDontSee($privateHeader)
                ->assertDontSee($privateQuery);
            self::assertStringContainsString('sandbox allow-scripts', $saved->headers->get('Content-Security-Policy'));
            config(['app.debug' => false]);
            $this->get($url)
                ->assertOk()
                ->assertSee('application.exception')
                ->assertDontSee('Saved original UI exception');
            config(['app.debug' => true]);
            self::assertSame(parse_url(config('app.url'), PHP_URL_HOST), parse_url($url, PHP_URL_HOST));
            $this->get('https://demo-insurance-broker.insure360.test' . parse_url($url, PHP_URL_PATH) . '?' . parse_url($url, PHP_URL_QUERY))->assertNotFound();
            $files = Storage::disk('local_error_pages')->allFiles('local-error-pages');
            self::assertCount(1, $files);
            Storage::fake('local');
            Storage::disk('local')->put($files[0], Storage::disk('local_error_pages')->get($files[0]));
            Storage::disk('local_error_pages')->delete($files[0]);
            $reopened = $this->get($url)->assertOk();
            self::assertSame($saved->getContent(), $reopened->getContent());
            $this->get($url . '&changed=1')->assertForbidden();
            app()->instance('env', 'production');
            $this->get($url)->assertNotFound();
            app()->instance('env', 'local');
            auth('web')->logout();
            $this->get($url)->assertForbidden();
        } finally {
            app()->instance('env', 'testing');
            config(['app.debug' => $originalDebug]);
        }
    }

    public function test_temporary_central_work_preserves_authenticated_request_user_on_success_and_failure(): void
    {
        $this->enterPanel('insure360');
        $actor = auth('tenant')->user();
        $clientId = tenant('id');
        Route::middleware('web')
            ->get('/_context-resolver-check', function () use ($actor, $clientId) {
                self::assertSame($actor->getAuthIdentifier(), request()->user('tenant')?->getAuthIdentifier());
                foreach ([false, true] as $fail) {
                    try {
                        app(TenantContext::class)->central(function () use ($fail): void {
                            self::assertFalse(tenancy()->initialized);
                            if ($fail) {
                                throw new RuntimeException('Controlled context failure');
                            }
                        });
                    } catch (RuntimeException $exception) {
                        self::assertSame('Controlled context failure', $exception->getMessage());
                    }
                    self::assertSame($clientId, tenant('id'));
                    self::assertSame($actor->getAuthIdentifier(), request()->user('tenant')?->getAuthIdentifier());
                    self::assertSame($actor->authorizationTenantId(), request()->user('tenant')?->authorizationTenantId());
                }

                return response()->json(['restored' => true]);
            });
        $this->get('/_context-resolver-check')->assertOk()->assertJson(['restored' => true]);
    }

    public function test_tenant_exception_snapshot_is_generated_for_central_and_requires_developer_authorization(): void
    {
        $this->enterPanel('insure360');
        Storage::fake('local_error_pages');
        app()->instance('env', 'local');

        try {
            config(['app.debug' => true]);
            $this->withExceptionHandling();
            $captureContext = [];
            Route::middleware('web')
                ->get('/_tenant-ui-local-error', function () use (&$captureContext): void {
                    $captureContext = [
                        'local' => app()->isLocal(),
                        'tenant' => tenancy()->initialized,
                        'actor' => request()->user('tenant') !== null,
                        'livewire' => request()->hasHeader('X-Livewire'),
                    ];

                    throw new QueryException(
                        'tenant',
                        'select private_value from missing_test_table',
                        [],
                        new PDOException('SQLSTATE[42S02]: Base table or view not found: private_database.missing_test_table'),
                    );
                });
            Livewire::flushState();
            $response = $this->withHeader('X-Livewire', '1')->get('/_tenant-ui-local-error')->assertStatus(500);
            $this->flushHeaders();
            $url = $response->headers->get('X-Local-Error-URL');
            self::assertSame([
                'local' => true,
                'tenant' => true,
                'actor' => true,
                'livewire' => true,
            ], $captureContext);
            self::assertStringContainsString('text/html', $response->headers->get('Content-Type', ''));
            self::assertNotNull($url);
            self::assertSame(parse_url(config('app.url'), PHP_URL_HOST), parse_url($url, PHP_URL_HOST));
            $tenantHost = request()->getHost();
            tenancy()->end();
            $actor = TestRecordSeeder::create(CentralUser::class, ['is_active' => true]);
            $actor->givePermissionTo(Permission::findOrCreate('view_developer', 'web'));
            $this->actingAs($actor, 'web');
            Filament::setCurrentPanel(Filament::getPanel('central'));
            $host = parse_url(config('app.url'), PHP_URL_HOST);
            $this->withServerVariables(['HTTP_HOST' => $host, 'SERVER_NAME' => $host]);
            $response->assertDontSee('database.missing_table')->assertDontSee('private_value');
            config(['app.debug' => false]);
            $this->get($url)
                ->assertOk()
                ->assertHeader('X-Original-Status', '500')
                ->assertSee('database.missing_table')
                ->assertSee('42S02')
                ->assertSee('The database query referenced a table that does not exist.')
                ->assertDontSee('private_value')
                ->assertDontSee('private_database');
            $actor->syncRoles([]);
            $actor->syncPermissions([]);
            $this->get($url)->assertForbidden();
            $this->get('https://' . $tenantHost . parse_url($url, PHP_URL_PATH) . '?' . parse_url($url, PHP_URL_QUERY))->assertNotFound();
        } finally {
            app()->instance('env', 'testing');
        }
    }

    public function test_completed_architecture_scan_explains_review_checks_and_rerun_without_executing_a_command(): void
    {
        $this->enterPanel('central');
        ComplianceRun::create([
            'source_hash' => str_repeat('a', 64),
            'analyzer_version' => ArchitectureAnalyzer::VERSION,
            'created_at' => now(),
            'report' => [
                'verdict' => 'blocked',
                'blocking_count' => 1,
                'findings' => [],
                'categories' => [],
            ],
        ]);

        Livewire::test(ArchitectureCompliance::class)
            ->assertSuccessful()
            ->assertSee('What to do next')
            ->assertSee('Review findings')
            ->assertSee('php artisan architecture:check')
            ->assertSee('does not update this page or apply fixes');
    }
}
