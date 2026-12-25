<?php

declare(strict_types=1);

namespace Modules\CMS\Enums;

use Filament\Support\Contracts\HasLabel;

enum MenuTypeEnum: string implements HasLabel
{
    case FooterPrimary = 'footer_primary';
    case FooterSecondary = 'footer_secondary';
    case Header = 'header';
    case HeaderButtons = 'header_buttons';

    public function getLabel(): string
    {
        return __("cms::enum_labels.menu_type_enum.{$this->value}");
    }
}
