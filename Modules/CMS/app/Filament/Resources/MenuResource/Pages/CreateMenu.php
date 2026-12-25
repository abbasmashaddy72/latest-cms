<?php

declare(strict_types=1);

namespace Modules\CMS\Filament\Resources\MenuResource\Pages;

use Filament\Resources\Pages\CreateRecord;
use LaraZeus\SpatieTranslatable\Actions\LocaleSwitcher;
use LaraZeus\SpatieTranslatable\Resources\Pages\CreateRecord\Concerns\Translatable;
use Modules\CMS\Filament\Concerns\PreviewsMenus;
use Modules\CMS\Filament\Resources\MenuResource;

class CreateMenu extends CreateRecord
{
    use PreviewsMenus;
    use Translatable;

    protected static string $resource = MenuResource::class;

    protected function getHeaderActions(): array
    {
        return [LocaleSwitcher::make()];
    }
}
