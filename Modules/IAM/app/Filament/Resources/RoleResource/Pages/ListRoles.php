<?php

declare(strict_types=1);

namespace Modules\IAM\Filament\Resources\RoleResource\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Modules\Filament\Resources\Pages\Concerns\HasResourcePageTitle;
use Modules\Filament\Tables\HasScopedResizableColumns;
use Modules\IAM\Filament\Resources\RoleResource;

class ListRoles extends ListRecords
{
    use HasResourcePageTitle;
    use HasScopedResizableColumns;

    protected static string $resource = RoleResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
