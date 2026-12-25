<?php

declare(strict_types=1);

namespace Modules\CMS\Enums;

use Filament\Support\Contracts\HasLabel;

/** Fixed application choices; persisted values are unchanged. */
enum FormSubmissionStatusEnum: string implements HasLabel
{
    case New = 'new';
    case Reviewed = 'reviewed';
    case Closed = 'closed';

    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $case) {
            $options[$case->value] = $case->getLabel();
        }

        return $options;
    }

    public function getLabel(): string
    {
        return __('cms::enum_labels.form_submission_status_enum.' . $this->value);
    }
}
