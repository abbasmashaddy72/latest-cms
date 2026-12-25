<?php

declare(strict_types=1);

namespace Modules\CMS\Enums;

use Filament\Support\Contracts\HasLabel;

enum AspectRatioEnum: string implements HasLabel
{
    case RATIO_16_9 = '16/9';
    case RATIO_1_1 = '1/1';
    case RATIO_21_9 = '21/9';
    case RATIO_3_2 = '3/2';
    case RATIO_3_4 = '3/4';
    case RATIO_4_3 = '4/3';
    case RATIO_9_16 = '9/16';

    public function getLabel(): string
    {
        return __("cms::enum_labels.aspect_ratio_enum.{$this->value}");
    }
}
