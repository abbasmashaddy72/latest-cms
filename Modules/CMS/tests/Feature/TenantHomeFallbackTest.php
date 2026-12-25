<?php

declare(strict_types=1);

namespace Modules\CMS\Tests\Feature;

use Modules\Base\Tests\Concerns\TenantTestFixtures;
use Modules\CMS\Models\Page;
use Modules\CMS\Settings\WebsiteSettings;
use Modules\Filament\Support\PanelIds;
use Modules\Tenant\Services\SubscriptionManager;
use Tests\TestCase;

class TenantHomeFallbackTest extends TestCase
{
    use TenantTestFixtures;

    public function test_insurance_tenant_without_cms_reaches_its_panel_from_the_homepage(): void
    {
        $tenant = $this->phaseTenant('insurance-home', ['incore']);
        self::assertTrue($tenant->hasPanel(PanelIds::TENANT));
        self::assertFalse($tenant->hasModule('cms'));

        $this->get('http://insurance-home.example.test/')->assertRedirect('http://insurance-home.example.test/insure360');
        $this->get('http://insurance-home.example.test/missing-page')->assertNotFound();
        self::assertFalse(tenancy()->initialized);

        app(SubscriptionManager::class)->cancel($tenant->subscriptions()->firstOrFail());
        $this->get('http://insurance-home.example.test/')->assertNotFound();
    }

    public function test_tenant_cms_home_and_explicitly_disabled_website_keep_their_behavior(): void
    {
        config(['cms.enabled' => true]);
        $this->withoutVite();
        $tenant = $this->phaseTenant('website-home', ['cms']);
        $tenant->run(function (): void {
            Page::create([
                'title' => 'Tenant published home',
                'slug' => 'home',
                'is_front_page' => true,
                'status' => 'Published',
            ]);
        });

        $this->get('http://website-home.example.test/')->assertOk()->assertSee('Tenant published home');
        $tenant->run(fn () => app(WebsiteSettings::class)->fill(['enabled' => false])->save());
        $this->get('http://website-home.example.test/')->assertNotFound();
        $this->get('http://unknown-home.example.test/')->assertNotFound();
        self::assertFalse(tenancy()->initialized);
    }
}
