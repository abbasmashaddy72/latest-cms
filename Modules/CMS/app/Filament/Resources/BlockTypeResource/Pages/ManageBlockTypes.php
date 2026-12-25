<?php

declare(strict_types=1);

namespace Modules\CMS\Filament\Resources\BlockTypeResource\Pages;

use Filament\Resources\Pages\ManageRecords;
use Modules\CMS\Filament\Resources\BlockTypeResource;
use Modules\Filament\Resources\Pages\Concerns\HasResourcePageTitle;
use Modules\Filament\Tables\HasScopedResizableColumns;

class ManageBlockTypes extends ManageRecords
{
    use HasResourcePageTitle;
    use HasScopedResizableColumns;

    protected static string $resource = BlockTypeResource::class;

    protected function getHeaderActions(): array
    {
        // Vue components are defined in code; new types cannot be created here.
        return [];
    }
}
