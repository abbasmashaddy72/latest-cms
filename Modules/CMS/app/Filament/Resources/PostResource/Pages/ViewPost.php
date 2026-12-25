<?php

declare(strict_types=1);

namespace Modules\CMS\Filament\Resources\PostResource\Pages;

use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use LaraZeus\SpatieTranslatable\Actions\LocaleSwitcher;
use LaraZeus\SpatieTranslatable\Resources\Pages\ViewRecord\Concerns\Translatable;
use Modules\CMS\Filament\Concerns\ShowsPublishedContent;
use Modules\CMS\Filament\Resources\PostResource;

class ViewPost extends ViewRecord
{
    use ShowsPublishedContent;
    use Translatable;

    protected static string $resource = PostResource::class;

    protected function getHeaderActions(): array
    {
        return [
            LocaleSwitcher::make(),
            EditAction::make(),
        ];
    }
}
