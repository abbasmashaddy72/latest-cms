<?php

declare(strict_types=1);

namespace Modules\Filament\Tests\Feature;

use Carbon\Carbon;
use Filament\Schemas\Schema;
use Malzariey\FilamentDaterangepickerFilter\Fields\DateRangePicker;
use Modules\Base\Traits\HasDateRangeParser;
use Modules\Filament\Support\IndianFinancialYear;
use Modules\Filament\Tests\Fixtures\InfrastructureForm;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class FinancialYearRangesTest extends TestCase
{
    public static function boundaries(): array
    {
        return [
            'before April' => ['2026-03-31 12:00:00', '2025-04-01', '2026-03-31'],
            'April first' => ['2026-04-01 00:00:00', '2026-04-01', '2027-03-31'],
            'leap year' => ['2024-02-29 12:00:00', '2023-04-01', '2024-03-31'],
        ];
    }

    public function test_shared_comparison_windows_preserve_financial_years_and_leap_day_lengths(): void
    {
        $parser = new class
        {
            use HasDateRangeParser;

            public function previous(array $dates): array
            {
                [$start, $end] = $this->parseDateRange($dates);

                return array_map(fn (Carbon $date): string => $date->toDateString(), $this->previousDateRange($start, $end));
            }
        };
        self::assertSame(['2022-04-01', '2023-03-31'], $parser->previous(['2023-04-01', '2024-03-31']));
        self::assertSame(['2024-02-25', '2024-02-27'], $parser->previous(['2024-02-28', '2024-03-01']));
        self::assertSame(['2026-03-31', '2026-03-31'], $parser->previous(['2026-04-01', '2026-04-01']));
    }

    #[DataProvider('boundaries')]
    public function test_financial_year_boundaries_and_last_year(string $time, string $from, string $to): void
    {
        config(['app.timezone' => 'Asia/Kolkata']);
        $this->travelTo(Carbon::parse($time, 'Asia/Kolkata'));
        [$start, $end] = IndianFinancialYear::range();
        self::assertSame($from, $start->toDateString());
        self::assertSame($to, $end->toDateString());
        self::assertSame('Asia/Kolkata', $start->timezoneName);
        [$previousStart, $previousEnd] = IndianFinancialYear::range(-1);
        self::assertSame($start->subYear()->toDateString(), $previousStart->toDateString());
        self::assertSame($end->subYear()->toDateString(), $previousEnd->toDateString());
    }

    public function test_global_presets_are_dynamic_and_custom_presets_remain_available(): void
    {
        config(['app.timezone' => 'Asia/Kolkata']);
        $this->travelTo(Carbon::parse('2026-03-31 18:45:00', 'UTC'));
        $schema = Schema::make(new InfrastructureForm)->components([DateRangePicker::make('dates')]);
        $picker = $schema->getComponents()[0];
        $ranges = $picker->getRanges();
        self::assertCount(12, $ranges);
        self::assertSame(['2026-04-01', '2026-06-30'], $ranges[__('filament-infrastructure::dashboard.current_quarter')]);
        self::assertSame(['2026-01-01', '2026-03-31'], $ranges[__('filament-infrastructure::dashboard.last_quarter')]);
        self::assertSame(['2026-04-01', '2027-03-31'], $ranges[__('filament-infrastructure::dashboard.current_financial_year')]);
        self::assertSame(['2025-04-01', '2026-03-31'], $ranges[__('filament-infrastructure::dashboard.last_financial_year')]);
        $picker->ranges(['Custom' => ['2026-01-01', '2026-01-10']]);
        self::assertSame(['Custom' => ['2026-01-01', '2026-01-10']], $picker->getRanges());
        $this->travelTo(Carbon::parse('2027-04-01 00:01:00', 'Asia/Kolkata'));
        self::assertSame('2027-04-01', IndianFinancialYear::range()[0]->toDateString());
    }
}
