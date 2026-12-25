<?php

declare(strict_types=1);

namespace Modules\CMS\Tests\Feature;

use Modules\Base\Modules\ModuleRegistry;
use Modules\CMS\Database\Seeders\CMSDatabaseSeeder;
use Modules\CMS\Models\Page;
use Modules\CMS\Services\DataSources;
use Modules\Tenant\Services\ModuleManager;
use Tests\Support\FilamentRuntimeTestCase;

class TenantWebsiteInitializationTest extends FilamentRuntimeTestCase
{
    public function test_entitled_tenant_receives_only_coming_soon_and_reactivation_preserves_it(): void
    {
        $this->enterPanel('insure360');
        $this->seed(CMSDatabaseSeeder::class);
        self::assertSame(1, Page::count());
        $page = Page::sole();
        self::assertSame('coming-soon', $page->slug);
        $page->update(['title' => 'Custom tenant site']);
        $this->seed(CMSDatabaseSeeder::class);
        self::assertSame(1, Page::count());
        self::assertSame('Custom tenant site', $page->fresh()->title);
    }

    public function test_unavailable_module_creates_no_website_records(): void
    {
        $this->enterPanel('insure360');
        $before = Page::count();
        $modules = $this->createMock(ModuleManager::class);
        $modules->expects($this->atLeastOnce())
            ->method('isAvailable')
            ->with('cms')
            ->willReturn(false);
        app()->instance(ModuleManager::class, $modules);
        $this->seed(CMSDatabaseSeeder::class);
        self::assertSame($before, Page::count());
    }

    public function test_registered_public_sources_are_isolated_between_tenant_databases(): void
    {
        $this->enterPanel('insure360');
        $first = (string) tenant('id');
        Page::firstOrCreate(['slug' => 'tenant-one-public'], ['title' => 'Tenant one only', 'status' => 'published']);
        $other = $this->phaseTenant('website-isolation-' . bin2hex(random_bytes(4)), array_keys(app(ModuleRegistry::class)->commercial()));
        $other->run(function (): void {
            Page::firstOrCreate(['slug' => 'tenant-two-public'], ['title' => 'Tenant two only', 'status' => 'published']);
            self::assertNotContains('Tenant one only', app(DataSources::class)
                ->records('pages')
                ->pluck('title')
                ->all());
        });
        self::assertSame($first, (string) tenant('id'));
        self::assertNotContains('Tenant two only', app(DataSources::class)
            ->records('pages')
            ->pluck('title')
            ->all());
    }
}
