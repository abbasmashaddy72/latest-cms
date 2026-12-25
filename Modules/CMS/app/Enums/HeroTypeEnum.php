<?php

declare(strict_types=1);

namespace Modules\CMS\Enums;

use Filament\Support\Contracts\HasLabel;

enum HeroTypeEnum: string implements HasLabel
{
    case Image = 'image';
    case ImageWithVideo = 'image_with_video';
    case Sliders = 'sliders';

    public function getLabel(): string
    {
        return __("cms::enum_labels.hero_type_enum.{$this->value}");
    }
}
