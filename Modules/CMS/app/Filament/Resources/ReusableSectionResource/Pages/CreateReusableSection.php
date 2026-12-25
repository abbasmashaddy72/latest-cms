<?php

declare(strict_types=1);

namespace Modules\CMS\Filament\Resources\ReusableSectionResource\Pages;

use Filament\Resources\Pages\CreateRecord;
use LaraZeus\SpatieTranslatable\Resources\Pages\CreateRecord\Concerns\Translatable;
use Modules\CMS\Filament\Concerns\CreatesDrafts;
use Modules\CMS\Filament\Concerns\HasContentHistory;
use Modules\CMS\Filament\Resources\PageResource\Pages\Concerns\HasPreviewModal;
use Modules\CMS\Filament\Resources\ReusableSectionResource;

class CreateReusableSection extends CreateRecord
{
    use CreatesDrafts, Translatable {
        CreatesDrafts::handleRecordCreation insteadof Translatable;
    }
    use HasContentHistory;
    use HasPreviewModal;

    protected static string $resource = ReusableSectionResource::class;
}
