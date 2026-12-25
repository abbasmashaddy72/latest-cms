<?php

declare(strict_types=1);

namespace Modules\Base\Database;

use Carbon\Carbon;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;

class DateBounds
{
    public static function forColumn(Model $model, string $column, DateTimeInterface|string $start, DateTimeInterface|string $end): array
    {
        $start = Carbon::parse($start)->startOfDay();
        $end = Carbon::parse($end)->endOfDay();
        $column = str_contains($column, '.') ? substr($column, strrpos($column, '.') + 1) : $column;
        $cast = explode(':', $model->getCasts()[$column] ?? '')[0];

        return in_array($cast, [
            'date',
            'immutable_date',
        ], true) ? [
            $start->toDateString(),
            $end->toDateString(),
        ] : [
            $start,
            $end,
        ];
    }
}
