<?php

declare(strict_types=1);

namespace Modules\Base\Traits;

use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

trait HasDateRangeParser
{
    /** @return array{Carbon, Carbon} */
    protected function previousDateRange(Carbon $start, Carbon $end): array
    {
        if ($start->format('m-d') === '04-01' && $end->format('Y-m-d') === $start->copy()->addYear()->subDay()->format('Y-m-d')) {
            return [$start->copy()->subYear(), $end->copy()->subYear()->endOfDay()];
        }

        return [
            $start->copy()->subDays((int) $start->diffInDays($end->copy()->startOfDay()) + 1),
            $start->copy()->subDay()->endOfDay(),
        ];
    }

    /**
     * Parse and normalize date range into Carbon instances (startOfDay → endOfDay).
     */
    protected function parseDateRange(string|array $dateFilter): array
    {
        if (is_array($dateFilter)) {
            if (count($dateFilter) !== 2) {
                throw ValidationException::withMessages(['dateRange' => __('base::messages.validation.date_range')]);
            }
            [$startDate, $endDate] = array_values($dateFilter);
        } elseif (str_contains($dateFilter, ' - ')) {
            [$startDate, $endDate] = explode(' - ', $dateFilter, 2);
        } else {
            throw ValidationException::withMessages(['dateRange' => __('base::messages.validation.date_range')]);
        }
        $start = $this->toCarbon($startDate)->startOfDay();
        $end = $this->toCarbon($endDate)->endOfDay();

        if ($end->lessThan($start) || $start->diffInDays($end) > 366) {
            throw ValidationException::withMessages(['dateRange' => __('base::messages.validation.date_range')]);
        }

        return [
            $start,
            $end,
        ];
    }

    /**
     * Convert string to Carbon (supports Y-m-d and d/m/Y).
     */
    protected function toCarbon(string|Carbon $date): Carbon
    {
        if ($date instanceof Carbon) {
            return $date->copy();
        }
        $date = trim($date);

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
            [$year, $month, $day] = array_map('intval', explode('-', $date));

            if (checkdate($month, $day, $year)) {
                return Carbon::createFromFormat('!Y-m-d', $date);
            }
        }

        if (preg_match('/^\d{2}\/\d{2}\/\d{4}$/', $date)) {
            [$day, $month, $year] = array_map('intval', explode('/', $date));

            if (checkdate($month, $day, $year)) {
                return Carbon::createFromFormat('!d/m/Y', $date);
            }
        }

        throw ValidationException::withMessages(['dateRange' => __('base::messages.validation.date_range')]);
    }
}
