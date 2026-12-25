<?php

declare(strict_types=1);

namespace Modules\Filament\Support;

use Carbon\CarbonImmutable;

class IndianFinancialYear
{
    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    public static function range(int $offset = 0): array
    {
        $today = CarbonImmutable::now(config('app.timezone'));
        $year = $today->year - ($today->month < 4 ? 1 : 0) + $offset;
        $start = $today->setDate($year, 4, 1)->startOfDay();

        return [$start, $start->addYear()->subDay()->endOfDay()];
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function presets(): array
    {
        $now = CarbonImmutable::now(config('app.timezone'));
        $ranges = [
            __('filament-daterangepicker-filter::message.today') => [$now, $now],
            __('filament-daterangepicker-filter::message.yesterday') => [$now->subDay(), $now->subDay()],
            __('filament-daterangepicker-filter::message.last_7_days') => [$now->subDays(6), $now],
            __('filament-daterangepicker-filter::message.last_30_days') => [$now->subDays(29), $now],
            __('filament-daterangepicker-filter::message.this_month') => [$now->startOfMonth(), $now->endOfMonth()],
            __('filament-daterangepicker-filter::message.last_month') => [$now->subMonthNoOverflow()->startOfMonth(), $now->subMonthNoOverflow()->endOfMonth()],
            __('filament-infrastructure::dashboard.current_quarter') => [$now->startOfQuarter(), $now->endOfQuarter()],
            __('filament-infrastructure::dashboard.last_quarter') => [$now->subQuarter()->startOfQuarter(), $now->subQuarter()->endOfQuarter()],
            __('filament-daterangepicker-filter::message.this_year') => [$now->startOfYear(), $now->endOfYear()],
            __('filament-daterangepicker-filter::message.last_year') => [$now->subYear()->startOfYear(), $now->subYear()->endOfYear()],
            __('filament-infrastructure::dashboard.current_financial_year') => self::range(),
            __('filament-infrastructure::dashboard.last_financial_year') => self::range(-1),
        ];

        return array_map(fn (array $dates): array => array_map(fn (CarbonImmutable $date): string => $date->toDateString(), $dates), $ranges);
    }
}
