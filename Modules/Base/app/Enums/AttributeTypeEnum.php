<?php

declare(strict_types=1);

namespace Modules\Base\Enums;

use Modules\Base\Contracts\HasLabel;

enum AttributeTypeEnum: string implements HasLabel
{
    case Checkbox = 'checkbox';
    case Date = 'date';
    case DateTime = 'datetime';
    case Number = 'number';
    case Radio = 'radio';
    case Select = 'select';
    case Text = 'text';
    case TextArea = 'textarea';

    public function getLabel(): string
    {
        return __("base::enum_labels.attribute_type_enum.{$this->value}");
    }
}
