<?php

declare(strict_types=1);

namespace Modules\CMS\Filament\Resources\CategoryResource\Pages;

use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use LaraZeus\SpatieTranslatable\Actions\LocaleSwitcher;
use LaraZeus\SpatieTranslatable\Resources\Pages\ViewRecord\Concerns\Translatable;
use Modules\CMS\Filament\Concerns\ShowsPublishedContent;
use Modules\CMS\Filament\Resources\CategoryResource;

class ViewCategory extends ViewRecord
{
    use ShowsPublishedContent;
    use Translatable;

    protected static string $resource = CategoryResource::class;

    protected function getHeaderActions(): array
    {
        return [
            LocaleSwitcher::make(),
            EditAction::make(),
        ];
    }
}
