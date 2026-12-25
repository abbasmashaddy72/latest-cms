<?php

declare(strict_types=1);

namespace Modules\Security\Filament\Central\Resources\BlacklistedIpResource\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Modules\Filament\Resources\Pages\Concerns\HasResourcePageTitle;
use Modules\Filament\Tables\HasScopedResizableColumns;
use Modules\Security\Filament\Central\Resources\BlacklistedIpResource;

class ManageBlacklistedIps extends ManageRecords
{
    use HasResourcePageTitle;
    use HasScopedResizableColumns;

    protected static string $resource = BlacklistedIpResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
