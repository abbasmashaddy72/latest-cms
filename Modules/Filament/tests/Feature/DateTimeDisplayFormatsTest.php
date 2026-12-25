<?php

declare(strict_types=1);

namespace Modules\Filament\Tests\Feature;

use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\TimePicker;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Schema;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Mockery;
use Modules\Filament\Tests\Fixtures\InfrastructureForm;
use Tests\TestCase;

class DateTimeDisplayFormatsTest extends TestCase
{
    public function test_filament_defaults_follow_current_runtime_configuration_and_revert(): void
    {
        $original = [
            'date_format' => config('platform.localization.date_format'),
            'date_time_format' => config('platform.localization.date_time_format'),
            'time_format' => config('platform.localization.time_format'),
        ];

        try {
            config([
                'platform.localization.date_format' => 'm/d/Y',
                'platform.localization.date_time_format' => 'm/d/Y h:i A',
                'platform.localization.time_format' => 'h:i A',
            ]);
            $table = Table::make(Mockery::mock(HasTable::class));
            $schema = Schema::make(new InfrastructureForm);
            self::assertSame('m/d/Y', $table->getDefaultDateDisplayFormat());
            self::assertSame('m/d/Y h:i A', $table->getDefaultDateTimeDisplayFormat());
            self::assertSame('h:i A', $table->getDefaultTimeDisplayFormat());
            self::assertSame('m/d/Y', $schema->getDefaultDateDisplayFormat());
            self::assertSame('h:i A', $schema->getDefaultTimeDisplayFormat());
            self::assertSame('m/d/Y h:i A', $schema->getDefaultDateTimeDisplayFormat());
            self::assertSame('m/d/Y', DatePicker::make('date')->getDisplayFormat());
            self::assertSame('m/d/Y h:i A', DateTimePicker::make('datetime')->getDisplayFormat());
            self::assertSame('h:i A', TimePicker::make('time')->getDisplayFormat());

            $entry = TextEntry::make('created_at')->dateTime();
            $schema->components([$entry]);
            $entry = $schema->getComponents()[0];
            self::assertSame('10/24/2026 01:45 PM', $entry->formatState('2026-10-24 13:45:00'));

            config([
                'platform.localization.date_format' => 'd.m.Y',
                'platform.localization.date_time_format' => 'd.m.Y H:i',
                'platform.localization.time_format' => 'H:i',
            ]);
            self::assertSame('24.10.2026 13:45', $entry->formatState('2026-10-24 13:45:00'));
            self::assertSame('d.m.Y', $table->getDefaultDateDisplayFormat());
            self::assertSame('H:i', TimePicker::make('changed_time')->getDisplayFormat());
        } finally {
            config([
                'platform.localization.date_format' => $original['date_format'],
                'platform.localization.date_time_format' => $original['date_time_format'],
                'platform.localization.time_format' => $original['time_format'],
            ]);
        }
    }
}
