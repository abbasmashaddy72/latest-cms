<?php

declare(strict_types=1);

namespace Modules\Filament\Resources\Pages\Concerns;

use Illuminate\Contracts\Support\Htmlable;

/** List and management pages use the same terminology as their navigation item. */
trait HasResourcePageTitle
{
    public function getTitle(): string|Htmlable
    {
        return static::getResource()::getNavigationLabel();
    }
}
