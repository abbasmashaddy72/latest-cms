<?php

declare(strict_types=1);

namespace Modules\CMS\Tests\Feature;

use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Modules\CMS\Filament\Pages\WebsiteSettingsPage;
use Modules\CMS\Http\Middleware\InitializeWebsiteContext;
use Modules\Filament\Help\PageHelpRegistry;
use Modules\IAM\Models\TenantUser;
use Spatie\Permission\Models\Permission;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\FilamentRuntimeTestCase;
use Tests\Support\TestRecordSeeder;

class TenantCmsPanelRuntimeTest extends FilamentRuntimeTestCase
{
    public function test_website_settings_livewire_uses_the_current_panel_guard_after_context_restoration(): void
    {
        $this->enterPanel('insure360');
        $panel = Filament::getPanel('cms');
        $previousGuard = $panel->getAuthGuard();
        $panel->authGuard('tenant');
        Filament::setCurrentPanel($panel);
        auth()->shouldUse('web');

        try {
            self::assertTrue(Filament::auth()->user()->can('manage_website_settings'));
            self::assertTrue(WebsiteSettingsPage::canAccess());
            Livewire::test(WebsiteSettingsPage::class)
                ->assertSuccessful()
                ->set('data.location.latitude', null)
                ->assertSuccessful()
                ->assertSee('How to use this page: Website settings');
            $restricted = TestRecordSeeder::create(TenantUser::class, ['is_active' => true]);
            $restricted->givePermissionTo(Permission::findOrCreate('page_WebsiteSettingsPage', 'tenant'));
            $this->actingAs($restricted, 'tenant');
            auth()->shouldUse('web');
            self::assertFalse(WebsiteSettingsPage::canAccess());
            self::assertNull(app(PageHelpRegistry::class)->forScopes([WebsiteSettingsPage::class]));
        } finally {
            $panel->authGuard($previousGuard);
        }
    }

    public function test_actual_website_middleware_switches_cms_guard_and_restores_tenant_context(): void
    {
        $this->enterPanel('insure360');
        $panel = Filament::getPanel('cms');
        $originalGuard = $panel->getAuthGuard();
        $tenantId = (string) tenant('id');
        $request = Request::create(URL::to($panel->getPath()));
        config(['cms.enabled' => true]);
        $response = app(InitializeWebsiteContext::class)->handle($request, function () use ($panel, $tenantId): Response {
            self::assertSame('tenant', $panel->getAuthGuard());
            self::assertSame($tenantId, (string) tenant('id'));
            Filament::setCurrentPanel($panel);
            self::assertSame(0, Artisan::call('permissions:generate', [
                '--scope' => 'tenant',
                '--tenant' => $tenantId,
                '--panel' => $panel->getId(),
            ]), Artisan::output());
            Filament::bootCurrentPanel();
            self::assertIsArray(Filament::getNavigation());

            foreach ($panel->getResources() as $resource) {
                if ($resource::canAccess()) {
                    Livewire::test($resource::getPages()['index']->getPage())
                        ->assertSuccessful()
                        ->call('loadTable')
                        ->assertSuccessful();
                }
            }

            return new Response('tenant-cms');
        });
        self::assertSame('tenant-cms', $response->getContent());
        self::assertSame($originalGuard, $panel->getAuthGuard());
        self::assertSame($tenantId, (string) tenant('id'));
    }
}
