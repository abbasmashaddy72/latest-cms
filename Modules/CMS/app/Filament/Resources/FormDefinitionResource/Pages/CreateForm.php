<?php

declare(strict_types=1);

namespace Modules\CMS\Filament\Resources\FormDefinitionResource\Pages;

use Filament\Resources\Pages\CreateRecord;
use Modules\CMS\Filament\Resources\FormDefinitionResource;

class CreateForm extends CreateRecord
{
    protected static string $resource = FormDefinitionResource::class;
}
