<?php

declare(strict_types=1);

namespace Modules\Filament\Tests\Unit;

use Filament\Navigation\NavigationGroup;
use Tests\TestCase;

class NavigationGroupDefaultsTest extends TestCase
{
    public function test_unlabelled_navigation_group_is_not_collapsed(): void
    {
        self::assertFalse(NavigationGroup::make()->isCollapsed());
    }

    public function test_labelled_group_is_not_collapsed_unless_explicitly_requested(): void
    {
        self::assertFalse(NavigationGroup::make()
            ->label('Administration')
            ->isCollapsed());
        self::assertTrue(NavigationGroup::make()
            ->label('Administration')
            ->collapsed()
            ->isCollapsed());
    }

    public function test_explicit_expanded_group_overrides_the_default(): void
    {
        self::assertFalse(NavigationGroup::make()
            ->label('Administration')
            ->collapsed(false)
            ->isCollapsed());
    }
}
