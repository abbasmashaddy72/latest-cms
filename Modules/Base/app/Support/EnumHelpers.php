<?php

declare(strict_types=1);

namespace Modules\Base\Support;

use Illuminate\Support\Collection;

class EnumHelpers
{
    /**
     * Retrieve all labels of an enum class using its getLabel method.
     */
    public static function getEnumLabels(string $enumClass): array
    {
        return array_map(fn ($case) => $case->getLabel(), $enumClass::cases());
    }

    /**
     * Filter enum statuses, excluding specified cases.
     */
    public static function getFilteredEnumStatuses(string $enumClass, array $excludedCases = []): array
    {
        return Collection::make($enumClass::cases())
            ->filter(fn ($status) => ! in_array($status->value, $excludedCases, true))
            ->mapWithKeys(fn ($status) => [$status->value => $status->getLabel()])
            ->toArray();
    }
}
