<?php

declare(strict_types=1);

namespace Modules\CMS\Filament\Resources\ReusableSectionResource\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Modules\CMS\Filament\Resources\ReusableSectionResource;
use Modules\Filament\Resources\Pages\Concerns\HasResourcePageTitle;
use Modules\Filament\Tables\HasScopedResizableColumns;

class ListReusableSections extends ListRecords
{
    use HasResourcePageTitle;
    use HasScopedResizableColumns;

    protected static string $resource = ReusableSectionResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
