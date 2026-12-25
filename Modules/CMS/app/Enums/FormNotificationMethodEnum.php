<?php

declare(strict_types=1);

namespace Modules\CMS\Enums;

use Filament\Support\Contracts\HasLabel;

/** Fixed application choices; persisted values are unchanged. */
enum FormNotificationMethodEnum: string implements HasLabel
{
    case Email = 'email';
    case Database = 'database';
    case Both = 'both';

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
        return __('cms::enum_labels.form_notification_method_enum.' . $this->value);
    }

    public function sendsEmail(): bool
    {
        return $this === self::Email || $this === self::Both;
    }

    public function sendsDatabase(): bool
    {
        return $this === self::Database || $this === self::Both;
    }
}
