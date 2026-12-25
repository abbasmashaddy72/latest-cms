<?php

declare(strict_types=1);

namespace Modules\Filament\Contracts;

interface HasWidgetConfiguration
{
    public function authorizeWidgetConfiguration(): void;
}
