<?php

declare(strict_types=1);

namespace Modules\CMS\Enums;

use Filament\Support\Contracts\HasLabel;

enum FooterTypeEnum: string implements HasLabel
{
    case DualTone = 'dual_tone';
    case Regular = 'regular';

    public function getLabel(): string
    {
        return __("cms::enum_labels.footer_type_enum.{$this->value}");
    }
}
