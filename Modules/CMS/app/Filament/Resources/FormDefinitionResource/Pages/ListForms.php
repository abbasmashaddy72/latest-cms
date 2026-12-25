<?php

declare(strict_types=1);

namespace Modules\CMS\Filament\Resources\FormDefinitionResource\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Modules\CMS\Filament\Resources\FormDefinitionResource;
use Modules\Filament\Resources\Pages\Concerns\HasResourcePageTitle;
use Modules\Filament\Tables\HasScopedResizableColumns;

class ListForms extends ListRecords
{
    use HasResourcePageTitle;
    use HasScopedResizableColumns;

    protected static string $resource = FormDefinitionResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
