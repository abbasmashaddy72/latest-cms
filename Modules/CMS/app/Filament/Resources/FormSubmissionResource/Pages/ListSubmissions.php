<?php

declare(strict_types=1);

namespace Modules\CMS\Filament\Resources\FormSubmissionResource\Pages;

use Filament\Resources\Pages\ListRecords;
use Modules\CMS\Filament\Resources\FormSubmissionResource;
use Modules\Filament\Resources\Pages\Concerns\HasResourcePageTitle;
use Modules\Filament\Tables\HasScopedResizableColumns;

class ListSubmissions extends ListRecords
{
    use HasResourcePageTitle;
    use HasScopedResizableColumns;

    protected static string $resource = FormSubmissionResource::class;
}
