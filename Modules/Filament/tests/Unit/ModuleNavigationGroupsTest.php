<?php

declare(strict_types=1);

namespace Modules\Filament\Tests\Unit;

use Filament\Navigation\NavigationGroup;
use Filament\Navigation\NavigationItem;
use InvalidArgumentException;
use Modules\Acct\Plugins\AcctPlugin;
use Modules\Comms\Plugins\CommsPlugin;
use Modules\Filament\Navigation\ModuleNavigationGroup;
use Modules\Filament\Navigation\ModuleNavigationGroups;
use Modules\InCore\Plugins\InCorePlugin;
use Modules\InMotor\Plugins\InMotorPlugin;
use Modules\Tenant\Plugins\TenantPlugin;
use Tests\TestCase;

class ModuleNavigationGroupsTest extends TestCase
{
    public function test_module_owns_translated_group_definition_and_panel_owns_order(): void
    {
        $groups = ModuleNavigationGroups::order([
            InCorePlugin::navigationGroup('insurance_masters'),
            CommsPlugin::navigationGroup('communications'),
            InMotorPlugin::navigationGroup('vehicle_masters'),
            AcctPlugin::navigationGroup('reports'),
        ]);

        self::assertCount(4, $groups);
        self::assertSame([
            __('incore::navigations.groups.insurance_masters'),
            __('comms::navigations.groups.communications'),
            __('inmotor::navigations.groups.vehicle_masters'),
            __('acct::navigations.groups.reports'),
        ], array_keys($groups));

        foreach ($groups as $group) {
            self::assertInstanceOf(NavigationGroup::class, $group);
        }
    }

    public function test_navigation_group_title_and_object_modes_share_the_same_label(): void
    {
        $group = InCorePlugin::navigationGroup('insurance_masters');

        self::assertInstanceOf(ModuleNavigationGroup::class, $group);
        self::assertSame(__('incore::navigations.groups.insurance_masters'), $group->getLabel());
        self::assertSame($group->getLabel(), InCorePlugin::navigationGroup('insurance_masters', title: true));
    }

    public function test_navigation_group_icon_falls_back_to_item_icons_without_erasing_definitions(): void
    {
        $configured = TenantPlugin::navigationGroup('client_management');
        $originalIcon = $configured->getIcon();
        self::assertNotNull($originalIcon);

        $rendered = clone $configured;
        $rendered->items([
            NavigationItem::make('Tenants')
                ->icon('heroicon-o-users')
                ->url('/tenants'),
        ]);

        self::assertNull($rendered->getIcon());
        self::assertSame($originalIcon, $configured->getIcon());
        self::assertSame('heroicon-o-users', $rendered->getItems()[0]->getIcon());

        $noItemIcons = clone $configured;
        $noItemIcons->items([NavigationItem::make('Tenants')->url('/tenants')]);
        self::assertSame($originalIcon, $noItemIcons->getIcon());
    }

    public function test_mixed_title_and_object_inputs_keep_panel_order(): void
    {
        $groups = ModuleNavigationGroups::order([
            TenantPlugin::navigationGroup('client_management', title: true),
            InCorePlugin::navigationGroup('insurance_masters'),
            CommsPlugin::navigationGroup('communications', title: true),
        ]);

        self::assertSame([
            __('tenant::navigations.groups.client_management'),
            __('incore::navigations.groups.insurance_masters'),
            __('comms::navigations.groups.communications'),
        ], array_keys($groups));
        self::assertNull(reset($groups)->getIcon());
    }

    public function test_unknown_navigation_group_fails_closed(): void
    {
        $this->expectException(InvalidArgumentException::class);
        InCorePlugin::navigationGroup('not_registered');
    }
}
