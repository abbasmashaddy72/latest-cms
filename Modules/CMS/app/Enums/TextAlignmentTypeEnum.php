<?php

declare(strict_types=1);

namespace Modules\CMS\Enums;

use Filament\Support\Contracts\HasLabel;

enum TextAlignmentTypeEnum: string implements HasLabel
{
    case Center = 'center';
    case Left = 'left';
    case Right = 'right';

    public function getLabel(): string
    {
        return __("cms::enum_labels.text_alignment_type_enum.{$this->value}");
    }
}
