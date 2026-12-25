<?php

declare(strict_types=1);

namespace Modules\Filament\Tests\Unit;

use Filament\Pages\Dashboard as BaseDashboard;
use Modules\Acct\Filament\Pages\AccountDashboard;
use Modules\Acct\Filament\Widgets\StatFinanceOverview;
use Modules\Filament\Central\Pages\Dashboard as CentralDashboard;
use Modules\Filament\Contracts\RequiresRecord;
use Modules\Filament\Navigation\BackNavigation;
use Modules\InCore\Filament\Pages\Dashboard;
use Tests\TestCase;

class CentralWidgetAndBackNavigationTest extends TestCase
{
    public function test_central_accounting_widgets_are_not_globally_blocked(): void
    {
        $excluded = config('filament-infrastructure.central_excluded_widget_modules', []);

        self::assertNotContains('acct', $excluded);
        self::assertContains('incore', $excluded);
        self::assertContains('inmotor', $excluded);
    }

    public function test_account_dashboard_declares_the_four_accounting_widgets(): void
    {
        self::assertCount(4, AccountDashboard::widgetCatalogueDefaults());
        self::assertSame(AccountDashboard::widgetCatalogueDefaults(), AccountDashboard::widgetCatalogueAvailable());
    }

    public function test_finance_widget_is_available_only_on_record_pages(): void
    {
        self::assertNotContains(StatFinanceOverview::class, AccountDashboard::widgetCatalogueDefaults());
        self::assertNotContains(StatFinanceOverview::class, AccountDashboard::widgetCatalogueAvailable());
        self::assertTrue(is_a(StatFinanceOverview::class, RequiresRecord::class, true));
        self::assertNull((new StatFinanceOverview)->record);
    }

    public function test_primary_dashboard_names_are_available_for_panel_local_returns(): void
    {
        self::assertTrue(is_subclass_of(CentralDashboard::class, BaseDashboard::class));
        self::assertTrue(is_subclass_of(Dashboard::class, BaseDashboard::class));
        self::assertTrue(class_exists(BackNavigation::class));
    }
}
