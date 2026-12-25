<?php

declare(strict_types=1);

namespace Modules\Filament\Tables;

use Illuminate\Support\Arr;

class FilterState
{
    public static function nonEmpty(array $filters): array
    {
        return array_filter($filters, fn ($filter): bool => collect(Arr::flatten((array) $filter))->contains(fn ($value): bool => filled($value)));
    }
}
