<?php

declare(strict_types=1);

namespace Modules\CMS\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum StatusEnum: string implements HasColor, HasLabel
{
    case Draft = 'draft';
    case Unpublished = 'unpublished';
    case Published = 'published';
    case Review = 'review';

    public function getColor(): string
    {
        return match ($this) {
            self::Draft, self::Unpublished => 'danger',
            self::Review => 'warning',
            self::Published => 'success',
        };
    }

    public function getLabel(): string
    {
        return __("cms::enum_labels.status_enum.{$this->value}");
    }
}
