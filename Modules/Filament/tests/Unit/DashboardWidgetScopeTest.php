<?php

declare(strict_types=1);

namespace Modules\Filament\Tests\Unit;

use Filament\Pages\Dashboard;
use Modules\Filament\Widgets\DashboardWidgetScope;
use PHPUnit\Framework\TestCase;

class DashboardWidgetScopeTest extends TestCase
{
    public function test_main_dashboard_excludes_widgets_owned_by_dedicated_dashboard(): void
    {
        $eligible = self::entries();
        $pages = [DedicatedAccountDashboardFixture::class, MainDashboardFixture::class];

        self::assertSame(
            ['central_health'],
            array_keys(DashboardWidgetScope::filter($eligible, 'dashboard', $pages)),
        );
        self::assertSame(
            ['central_health'],
            array_keys(DashboardWidgetScope::filter($eligible, 'configurable-dashboard', $pages)),
        );
    }

    public function test_dedicated_dashboard_retains_its_widgets(): void
    {
        $eligible = self::entries();

        self::assertSame(
            array_keys($eligible),
            array_keys(DashboardWidgetScope::filter($eligible, 'account-dashboard', [DedicatedAccountDashboardFixture::class])),
        );
    }

    public function test_only_registered_dashboard_pages_reserve_widgets(): void
    {
        self::assertSame(
            array_keys(self::entries()),
            array_keys(DashboardWidgetScope::filter(self::entries(), 'dashboard', [MainDashboardFixture::class])),
        );
    }

    private static function entries(): array
    {
        return [
            'account_overview' => [
                'owner' => 'acct',
                'definition' => (object) ['capability' => AccountWidgetFixture::class],
            ],
            'central_health' => [
                'owner' => 'filament',
                'definition' => (object) ['capability' => MainWidgetFixture::class],
            ],
        ];
    }
}

class DedicatedAccountDashboardFixture extends Dashboard
{
    public static function widgetCatalogueId(): string
    {
        return 'account-dashboard';
    }

    public static function widgetCatalogueAvailable(): array
    {
        return [AccountWidgetFixture::class];
    }
}

class MainDashboardFixture extends Dashboard
{
    public static function widgetCatalogueId(): string
    {
        return 'dashboard';
    }

    public static function widgetCatalogueAvailable(): array
    {
        return [MainWidgetFixture::class];
    }
}

class AccountWidgetFixture {}

class MainWidgetFixture {}
