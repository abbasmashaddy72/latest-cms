<?php

declare(strict_types=1);

namespace Modules\Base\Support;

use NumberFormatter;

class FormatHelpers
{
    public static function formatAddButtonLabel(?string $label = null): string
    {
        return $label ? __('base::labels.add') . " {$label}" : __('base::labels.add');
    }

    public static function formatCopyMessage(?string $label): string
    {
        return $label ? "{$label} " . __('base::messages.copied') : __('base::messages.copied');
    }

    public static function formatNumberShort(float|int|string $number, int $precision = 1): string
    {
        $number = (float) $number;

        if ($number < 1000) {
            return (string) $number;
        }
        $units = [
            'K',
            'M',
            'B',
            'T',
        ];
        $unitIndex = (int) floor(log10($number) / 3) - 1;

        return round($number / 1000 ** ($unitIndex + 1), $precision) . $units[$unitIndex];
    }

    public static function numberToWord(int|float|string $number, string $type = 'spellout', ?string $locale = null, ?string $currency = 'INR'): string
    {
        $locale ??= app()->getLocale();

        if (! class_exists(NumberFormatter::class)) {
            return (string) $number;
        }
        $formatterType = match ($type) {
            'ordinal' => NumberFormatter::ORDINAL,
            'currency' => NumberFormatter::CURRENCY,
            'spellout' => NumberFormatter::SPELLOUT,
            'short' => NumberFormatter::DECIMAL,
            default => NumberFormatter::SPELLOUT,
        };
        $formatter = new NumberFormatter($locale, $formatterType);

        return match ($type) {
            'currency' => $formatter->formatCurrency((float) $number, $currency ?? 'USD'),
            'short' => self::formatNumberShort($number),
            default => ucfirst($formatter->format($number) ?: (string) $number),
        };
    }
}
