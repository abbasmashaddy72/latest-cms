<?php

declare(strict_types=1);

namespace Modules\Filament\Central\Resources\CountryResource\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Modules\Filament\Central\Resources\CountryResource;
use Modules\Filament\Tables\HasScopedResizableColumns;

class ManageCountries extends ManageRecords
{
    use HasScopedResizableColumns;

    protected static string $resource = CountryResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
