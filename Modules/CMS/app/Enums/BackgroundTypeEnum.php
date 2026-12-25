<?php

declare(strict_types=1);

namespace Modules\CMS\Enums;

use Filament\Support\Contracts\HasLabel;

enum BackgroundTypeEnum: string implements HasLabel
{
    case Abstract = 'abstract';
    case Color = 'color';
    case Image = 'image';
    case None = 'none';

    public function getLabel(): string
    {
        return __("cms::enum_labels.background_type_enum.{$this->value}");
    }
}
