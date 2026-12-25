<?php

declare(strict_types=1);

namespace Modules\CMS\Filament\Resources\PageResource\Pages;

use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;
use LaraZeus\SpatieTranslatable\Actions\LocaleSwitcher;
use LaraZeus\SpatieTranslatable\Resources\Pages\EditRecord\Concerns\Translatable;
use Modules\CMS\Filament\Concerns\EditsDrafts;
use Modules\CMS\Filament\Concerns\HasContentHistory;
use Modules\CMS\Filament\Resources\PageResource;
use Modules\CMS\Filament\Resources\PageResource\Pages\Concerns\HasPreviewModal;

class EditPage extends EditRecord
{
    use EditsDrafts, Translatable {
        EditsDrafts::updatedActiveLocale insteadof Translatable;
        EditsDrafts::fillForm insteadof Translatable;
    }
    use HasContentHistory;
    use HasPreviewModal;

    protected static string $resource = PageResource::class;

    protected function getHeaderActions(): array
    {
        return [
            $this->publishDraftAction(),
            $this->unpublishAction(),
            LocaleSwitcher::make(),
            ViewAction::make(),
            ActionGroup::make([
                $this->historyAction(),
                $this->recoverPublishingAction(),
                DeleteAction::make(),
                ForceDeleteAction::make(),
                RestoreAction::make(),
            ])->label(__('cms::labels.edit_manage_label'))->icon('heroicon-o-ellipsis-vertical')->color('gray'),
        ];
    }
}
