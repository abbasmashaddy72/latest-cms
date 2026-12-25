<?php

declare(strict_types=1);

namespace Modules\Developer\Support;

use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Modules\Base\Modules\ModuleRegistry;

/**
 * Formats diagnostics for users without changing their stored identifiers.
 */
final class IssueDisplay
{
    public static function kind(?string $kind): string
    {
        return self::translateOrHeadline('kinds', $kind);
    }

    public static function kindColor(?string $kind): string
    {
        return match (strtolower(trim((string) $kind))) {
            'exception', 'failure', 'issue_pipeline' => 'danger',
            'permissions', 'security', 'firewall' => 'warning',
            'performance', 'job', 'queue', 'schedule' => 'info',
            default => 'gray',
        };
    }

    public static function module(?string $module): string
    {
        $key = strtolower(trim((string) $module));

        if ($key === '') {
            return '—';
        }

        $translation = 'developer::labels.issue_display.modules.' . $key;

        if (Lang::has($translation)) {
            return __($translation);
        }

        try {
            return app(ModuleRegistry::class)->get($key)->label;
        } catch (InvalidArgumentException) {
            return Str::headline($module);
        }
    }

    /** @return array<string, string> */
    public static function kindsFrom(iterable $values): array
    {
        $options = [];

        foreach ($values as $value) {
            if (! is_string($value) || trim($value) === '') {
                continue;
            }

            $options[$value] = self::kind($value);
        }

        asort($options, SORT_NATURAL | SORT_FLAG_CASE);

        return $options;
    }

    private static function translateOrHeadline(string $group, ?string $value): string
    {
        $value = trim((string) $value);

        if ($value === '') {
            return '—';
        }

        $key = 'developer::labels.issue_display.' . $group . '.' . strtolower($value);

        return Lang::has($key) ? __($key) : Str::headline($value);
    }
}
