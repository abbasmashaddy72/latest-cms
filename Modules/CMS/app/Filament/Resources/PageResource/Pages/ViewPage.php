<?php

declare(strict_types=1);

namespace Modules\CMS\Filament\Resources\PageResource\Pages;

use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use LaraZeus\SpatieTranslatable\Actions\LocaleSwitcher;
use LaraZeus\SpatieTranslatable\Resources\Pages\ViewRecord\Concerns\Translatable;
use Modules\CMS\Filament\Components\Forms\Actions\VisitAction;
use Modules\CMS\Filament\Concerns\HasContentHistory;
use Modules\CMS\Filament\Concerns\ShowsPublishedContent;
use Modules\CMS\Filament\Resources\PageResource;

class ViewPage extends ViewRecord
{
    use HasContentHistory;
    use ShowsPublishedContent;
    use Translatable;

    protected static string $resource = PageResource::class;

    protected function getHeaderActions(): array
    {
        return [
            LocaleSwitcher::make(),
            EditAction::make(),
            $this->previewAction(),
            VisitAction::make(),
        ];
    }
}
