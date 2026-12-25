<?php

declare(strict_types=1);

namespace Modules\CMS\Enums;

use Filament\Support\Contracts\HasLabel;

enum HeaderTypeEnum: string implements HasLabel
{
    case Clean = 'clean';
    case Colored = 'colored';

    public function getLabel(): string
    {
        return __("cms::enum_labels.header_type_enum.{$this->value}");
    }
}
