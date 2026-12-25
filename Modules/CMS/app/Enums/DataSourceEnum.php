<?php

declare(strict_types=1);

namespace Modules\CMS\Enums;

use Filament\Support\Contracts\HasDescription;
use Filament\Support\Contracts\HasLabel;

enum DataSourceEnum: string implements HasDescription, HasLabel
{
    case Collection = 'collection';
    case Model = 'model';

    public function getDescription(): string
    {
        return match ($this) {
            self::Model => 'Represents a single data model',
            self::Collection => 'Represents a collection of data models',
        };
    }

    public function getLabel(): string
    {
        return __("cms::enum_labels.data_source_enum.{$this->value}");
    }
}
