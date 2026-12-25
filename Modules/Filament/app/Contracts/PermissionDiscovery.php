<?php

declare(strict_types=1);

namespace Modules\Filament\Contracts;

use Filament\Panel;

interface PermissionDiscovery
{
    public function forPanel(Panel $panel, array $modules): array;
}
