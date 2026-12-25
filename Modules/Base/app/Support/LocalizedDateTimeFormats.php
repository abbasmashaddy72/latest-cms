<?php

declare(strict_types=1);

namespace Modules\Base\Support;

/** Human-readable display formats; never use these for persisted or exchanged timestamps. */
final class LocalizedDateTimeFormats
{
    public static function date(): string
    {
        return (string) (config('platform.localization.date_format') ?: 'd M Y');
    }

    public static function dateTime(): string
    {
        return (string) (config('platform.localization.date_time_format') ?: 'd M Y h:i A');
    }

    public static function time(): string
    {
        return (string) (config('platform.localization.time_format') ?: 'h:i A');
    }
}
