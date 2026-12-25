<?php

declare(strict_types=1);

namespace Modules\Security\Filament\Central\Resources\WhitelistedIpResource\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Modules\Filament\Resources\Pages\Concerns\HasResourcePageTitle;
use Modules\Filament\Tables\HasScopedResizableColumns;
use Modules\Security\Filament\Central\Resources\WhitelistedIpResource;

class ManageWhitelistedIps extends ManageRecords
{
    use HasResourcePageTitle;
    use HasScopedResizableColumns;

    protected static string $resource = WhitelistedIpResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
