<?php

declare(strict_types=1);

namespace Modules\Filament\Tests\Unit;

use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Tests\TestCase;

class RepeaterDefaultsTest extends TestCase
{
    public function test_table_repeaters_are_compact_by_default(): void
    {
        $repeater = Repeater::make('members')->table([TableColumn::make('Name')]);

        self::assertTrue($repeater->isTable());
        self::assertTrue($repeater->isCompact());
    }
}
