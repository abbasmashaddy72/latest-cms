<?php

declare(strict_types=1);

namespace Modules\CMS\Filament\Resources\ReusableSectionResource\Pages;

use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;
use LaraZeus\SpatieTranslatable\Resources\Pages\EditRecord\Concerns\Translatable;
use Modules\CMS\Filament\Concerns\EditsDrafts;
use Modules\CMS\Filament\Concerns\HasContentHistory;
use Modules\CMS\Filament\Resources\PageResource\Pages\Concerns\HasPreviewModal;
use Modules\CMS\Filament\Resources\ReusableSectionResource;

class EditReusableSection extends EditRecord
{
    use EditsDrafts, Translatable {
        EditsDrafts::updatedActiveLocale insteadof Translatable;
        EditsDrafts::fillForm insteadof Translatable;
    }
    use HasContentHistory;
    use HasPreviewModal;

    protected static string $resource = ReusableSectionResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->publishDraftAction(),
            $this->unpublishAction(),
            $this->previewAction(),
            $this->historyAction(),
            $this->recoverPublishingAction(),
            DeleteAction::make(),
            RestoreAction::make(),
            ForceDeleteAction::make(),
        ];
    }
}
