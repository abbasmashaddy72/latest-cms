<?php

declare(strict_types=1);

namespace Modules\CMS\Filament\Resources\CategoryResource\Pages;

use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;
use LaraZeus\SpatieTranslatable\Actions\LocaleSwitcher;
use LaraZeus\SpatieTranslatable\Resources\Pages\EditRecord\Concerns\Translatable;
use Modules\CMS\Filament\Concerns\EditsDrafts;
use Modules\CMS\Filament\Concerns\HasContentHistory;
use Modules\CMS\Filament\Resources\CategoryResource;
use Modules\CMS\Filament\Resources\PageResource\Pages\Concerns\HasPreviewModal;

class EditCategory extends EditRecord
{
    use EditsDrafts, Translatable {
        EditsDrafts::updatedActiveLocale insteadof Translatable;
        EditsDrafts::fillForm insteadof Translatable;
    }
    use HasContentHistory;
    use HasPreviewModal;

    protected static string $resource = CategoryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->publishDraftAction(),
            $this->unpublishAction(),
            $this->historyAction(),
            $this->recoverPublishingAction(),
            $this->previewAction(),
            LocaleSwitcher::make(),
            ViewAction::make(),
            DeleteAction::make(),
            ForceDeleteAction::make(),
            RestoreAction::make(),
        ];
    }
}
