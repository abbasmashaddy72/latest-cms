<?php

declare(strict_types=1);

namespace Modules\CMS\Filament\Resources\PageResource\Pages;

use Filament\Resources\Pages\CreateRecord;
use LaraZeus\SpatieTranslatable\Actions\LocaleSwitcher;
use LaraZeus\SpatieTranslatable\Resources\Pages\CreateRecord\Concerns\Translatable;
use Modules\CMS\Filament\Concerns\CreatesDrafts;
use Modules\CMS\Filament\Concerns\HasContentHistory;
use Modules\CMS\Filament\Resources\PageResource;
use Modules\CMS\Filament\Resources\PageResource\Pages\Concerns\HasPreviewModal;

class CreatePage extends CreateRecord
{
    use CreatesDrafts, Translatable {
        CreatesDrafts::handleRecordCreation insteadof Translatable;
    }
    use HasContentHistory;
    use HasPreviewModal;

    protected static string $resource = PageResource::class;

    protected function getHeaderActions(): array
    {
        return [LocaleSwitcher::make()];
    }
}
