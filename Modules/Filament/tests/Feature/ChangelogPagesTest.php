<?php

declare(strict_types=1);

namespace Modules\Filament\Tests\Feature;

use Livewire\Livewire;
use Mockery;
use Modules\Developer\Services\DeveloperAccess;
use Modules\Filament\Central\Pages\Changelog as CentralChangelog;
use Modules\Filament\CMS\Pages\Changelog as CmsChangelog;
use Modules\Filament\Insure360\Pages\Changelog as Insure360Changelog;
use Tests\Support\FilamentRuntimeTestCase;

class ChangelogPagesTest extends FilamentRuntimeTestCase
{
    public function test_central_changelog_page_renders_with_developer_tab(): void
    {
        $this->enterPanel('central');

        $user = auth('web')->user();
        if ($user && ! $user->hasRole('super_admin')) {
            $user->givePermissionTo('view_developer');
        }

        $component = Livewire::test(CentralChangelog::class)
            ->assertSuccessful()
            ->assertSet('showTabs', true)
            ->assertSee('Changelog')
            ->assertSee('Platform-level tenant lifecycle')
            ->assertSee('Central Changelog');

        self::assertSame('Changelog', CentralChangelog::getNavigationLabel());
        self::assertSame('Changelog', $component->instance()->getTitle());
        self::assertNull(CentralChangelog::getNavigationGroup());
    }

    public function test_central_changelog_tab_switching_works(): void
    {
        $this->enterPanel('central');

        $user = auth('web')->user();
        if ($user && ! $user->hasRole('super_admin')) {
            $user->givePermissionTo('view_developer');
        }

        $component = Livewire::test(CentralChangelog::class)
            ->assertSet('activeTab', 'central')
            ->call('setTab', 'developer')
            ->assertSet('activeTab', 'developer')
            ->assertSee('Developer Changelog');
    }

    public function test_central_changelog_developer_tab_access_denied_to_unauthorized_user(): void
    {
        $this->enterPanel('central');

        // Mock DeveloperAccess to disallow developer tab
        $mockAccess = $this->mock(DeveloperAccess::class);
        $mockAccess->shouldReceive('allows')->with('view_developer', Mockery::any())->andReturn(false);

        Livewire::test(CentralChangelog::class)
            ->assertDontSee('Developer Changelog')
            ->call('setTab', 'developer')
            ->assertForbidden();
    }

    public function test_central_changelog_filters_and_search(): void
    {
        $this->enterPanel('central');

        $component = Livewire::test(CentralChangelog::class)
            ->set('search', 'domain')
            ->assertSet('search', 'domain')
            ->set('statusFilter', 'verified')
            ->assertSet('statusFilter', 'verified')
            ->call('resetFilters')
            ->assertSet('search', '')
            ->assertSet('statusFilter', 'all');
    }

    public function test_tenant_client_changelog_page_renders_single_view(): void
    {
        $this->enterPanel('insure360');

        self::assertSame('Changelog', Insure360Changelog::getNavigationLabel());
        self::assertSame('Changelog', (new Insure360Changelog)->getTitle());
        self::assertNull(Insure360Changelog::getNavigationGroup());

        $component = Livewire::test(Insure360Changelog::class)
            ->assertSuccessful()
            ->assertSet('showTabs', false)
            ->assertSet('activeTab', 'insure360')
            ->assertSee('Operational features, policy workflows')
            ->assertDontSee('Central Changelog')
            ->assertDontSee('Developer Changelog');
    }

    public function test_tenant_client_changelog_search_and_pagination(): void
    {
        $this->enterPanel('insure360');

        $component = Livewire::test(Insure360Changelog::class)
            ->set('search', 'commission')
            ->assertSet('search', 'commission')
            ->call('loadMore')
            ->assertSet('perPage', 30);
    }

    public function test_cms_changelog_page_renders_single_view(): void
    {
        $this->enterPanel('cms');

        self::assertSame('Changelog', CmsChangelog::getNavigationLabel());
        self::assertSame('Changelog', (new CmsChangelog)->getTitle());
        self::assertNull(CmsChangelog::getNavigationGroup());

        $component = Livewire::test(CmsChangelog::class)
            ->assertSuccessful()
            ->assertSet('showTabs', false)
            ->assertSet('activeTab', 'cms')
            ->assertSee('Content management, visual page builder')
            ->assertDontSee('Central Changelog')
            ->assertDontSee('Developer Changelog');
    }
}
