<?php

declare(strict_types=1);

namespace Modules\Filament\Tests\Feature;

use Filament\Facades\Filament;
use Filament\Resources\Resource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\FilamentRuntimeTestCase;
use Tests\Support\RuntimeCases;

#[Group('slow')]
class RegisteredPanelRuntimeTest extends FilamentRuntimeTestCase
{
    #[DataProviderExternal(RuntimeCases::class, 'panels')]
    public function test_authenticated_navigation_resolves_real_routes_and_sorted_items(string $id): void
    {
        $panel = $this->enterPanel($id);
        self::assertSame($id, Filament::getCurrentOrDefaultPanel()->getId());
        $groups = Filament::getNavigation();

        foreach ($groups as $group) {
            $items = collect($group->getItems())->values()->all();
            $sorts = [];

            foreach ($items as $item) {
                self::assertNotSame('', trim(strip_tags((string) $item->getLabel())));
                self::assertNotEmpty($item->getUrl());
                $item->getIcon();
                $item->getBadge();
                $sorts[] = $item->getSort();

                if (! $item->shouldOpenUrlInNewTab()) {
                    $request = Request::create($item->getUrl());
                    self::assertNotNull(Route::getRoutes()->match($request));
                }
            }

            $expected = $sorts;
            sort($expected);
            self::assertSame($expected, $sorts, "{$id}: navigation item ordering");
        }

        foreach ($panel->getResources() as $resource) {
            self::assertTrue(is_subclass_of($resource, Resource::class));
            self::assertArrayHasKey('index', $resource::getPages());
            self::assertNotEmpty($resource::getUrl('index', panel: $id));
            $resource::getNavigationItems();
        }
    }

    #[DataProviderExternal(RuntimeCases::class, 'panels')]
    public function test_registered_panel_login_is_accessible_and_guard_is_isolated(string $id): void
    {
        $panel = $this->enterPanel($id);
        self::assertTrue(Filament::auth()->check());

        foreach (Filament::getPanels() as $other) {
            if ($other->getAuthGuard() !== $panel->getAuthGuard()) {
                self::assertFalse(Filament::auth()->user()->canAccessPanel($other));
            }
        }

        $this->logOutPanel();
        self::assertFalse(Filament::auth()->check());
        $this->get($panel->getLoginUrl())->assertSuccessful();
    }

    #[DataProviderExternal(RuntimeCases::class, 'panels')]
    public function test_logged_out_panel_guard_denies_resource_read_and_create_permissions(string $id): void
    {
        $panel = $this->enterPanel($id);
        $this->logOutPanel();
        self::assertFalse(Filament::auth()->check());

        foreach ($panel->getResources() as $resource) {
            self::assertFalse($resource::canViewAny(), "{$id}: {$resource} must deny unauthenticated listing");
            self::assertFalse($resource::canCreate(), "{$id}: {$resource} must deny unauthenticated creation");
        }
    }

    #[DataProviderExternal(RuntimeCases::class, 'panels')]
    public function test_actual_permission_commands_report_no_strict_audit_issues(string $id): void
    {
        $panel = $this->enterPanel($id);
        $arguments = [
            '--scope' => $panel->getAuthGuard() === 'web' ? 'central' : 'tenant',
            '--panel' => $id,
            '--strict' => true,
        ];

        if ($this->runtimeTenant !== null) {
            $arguments['--tenant'] = $this->runtimeTenant->getTenantKey();
        }

        self::assertSame(0, Artisan::call('permissions:audit-access', $arguments), Artisan::output());
    }
}
