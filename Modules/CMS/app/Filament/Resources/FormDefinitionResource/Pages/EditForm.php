<?php

declare(strict_types=1);

namespace Modules\CMS\Filament\Resources\FormDefinitionResource\Pages;

use Filament\Resources\Pages\EditRecord;
use Modules\CMS\Filament\Resources\FormDefinitionResource;

class EditForm extends EditRecord
{
    protected static string $resource = FormDefinitionResource::class;
}
