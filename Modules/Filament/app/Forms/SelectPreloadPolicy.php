<?php

declare(strict_types=1);

namespace Modules\Filament\Forms;

use Countable;
use Filament\Forms\Components\Select;
use Illuminate\Contracts\Support\Arrayable;
use ReflectionProperty;

final class SelectPreloadPolicy
{
    public const DEFAULT_LIMIT = 20;

    public static function shouldPreload(Select $select): bool
    {
        // Relationship and AJAX-backed options must not query the database
        // merely to decide whether to preload; the search endpoint stays lazy.
        if ($select->hasRelationship() || $select->hasDynamicSearchResults()) {
            return false;
        }

        // Filament 3 exposes getOptions(), which *evaluates* lazy closures.
        // Inspect the raw declaration instead to avoid executing arbitrary
        // option providers before the form is mounted.
        $rawOptions = (new ReflectionProperty(Select::class, 'options'))->getValue($select);

        if (is_string($rawOptions) && enum_exists($rawOptions)) {
            return true;
        }

        if (! is_array($rawOptions) && ! $rawOptions instanceof Arrayable) {
            // Closures and null values are not safe candidates for auto-preload.
            return false;
        }

        if ($rawOptions instanceof Arrayable && (! $rawOptions instanceof Countable || count($rawOptions) > self::DEFAULT_LIMIT)) {
            return false;
        }

        $options = $rawOptions instanceof Arrayable ? $rawOptions->toArray() : $rawOptions;

        // Grouped options count by selectable items, not headings.
        $count = 0;

        foreach ($options as $value) {
            $count += is_array($value) ? count($value) : 1;

            if ($count > self::DEFAULT_LIMIT) {
                return false;
            }
        }

        return $count > 0;
    }
}
