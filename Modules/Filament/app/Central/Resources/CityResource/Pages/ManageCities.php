<?php

declare(strict_types=1);

namespace Modules\Filament\Central\Resources\CityResource\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Modules\Filament\Central\Resources\CityResource;
use Modules\Filament\Tables\HasScopedResizableColumns;

class ManageCities extends ManageRecords
{
    use HasScopedResizableColumns;

    protected static string $resource = CityResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
