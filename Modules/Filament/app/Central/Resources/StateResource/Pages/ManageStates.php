<?php

declare(strict_types=1);

namespace Modules\Filament\Central\Resources\StateResource\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Modules\Filament\Central\Resources\StateResource;
use Modules\Filament\Tables\HasScopedResizableColumns;

class ManageStates extends ManageRecords
{
    use HasScopedResizableColumns;

    protected static string $resource = StateResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
