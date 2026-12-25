<?php

declare(strict_types=1);

namespace Modules\CMS\Enums;

use Filament\Support\Contracts\HasLabel;

enum CombinationTypeEnum: string implements HasLabel
{
    case RIGHT_LEFT_1_1 = '1:1';
    case RIGHT_LEFT_1_2 = '1:2';
    case RIGHT_LEFT_2_1 = '2:1';
    case TopBottom = '1by1';

    public function getLabel(): string
    {
        return __("cms::enum_labels.combination_type_enum.{$this->value}");
    }
}
