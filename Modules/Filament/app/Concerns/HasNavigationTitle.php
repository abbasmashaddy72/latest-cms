<?php

declare(strict_types=1);

namespace Modules\Filament\Concerns;

trait HasNavigationTitle
{
    public function getTitle(): string
    {
        return static::getNavigationLabel();
    }
}
