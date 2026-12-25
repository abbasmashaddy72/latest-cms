<?php

declare(strict_types=1);

namespace Modules\Base\Support;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use InvalidArgumentException;
use Modules\Base\Contracts\CurrencyContext;
use OverflowException;

class MoneyHelpers
{
    public static function normalize(int|float|string|null $value): string
    {
        return self::fromMinor(self::toMinor($value));
    }

    /** Round decimal input to two places, half away from zero, using integers. */
    public static function roundDecimal(int|float|string $value): string
    {
        $decimal = trim((string) $value);

        if (! preg_match('/^(-?)(\d+)(?:\.(\d+))?$/D', $decimal, $parts)) {
            throw new InvalidArgumentException('A finite decimal amount is required.');
        }
        $fraction = $parts[3] ?? '';
        $minor = self::toMinor($parts[2] . '.' . str_pad(substr($fraction, 0, 2), 2, '0'));

        if ((int) ($fraction[2] ?? '0') >= 5) {
            $minor = self::checkedAdd($minor, 1);
        }

        return self::fromMinor($parts[1] === '-' ? -$minor : $minor);
    }

    public static function add(int|float|string|null ...$values): string
    {
        $minor = 0;

        foreach ($values as $value) {
            $minor = self::checkedAdd($minor, self::toMinor($value));
        }

        return self::fromMinor($minor);
    }

    public static function subtract(int|float|string|null $minuend, int|float|string|null ...$subtrahends): string
    {
        $minor = self::toMinor($minuend);

        foreach ($subtrahends as $value) {
            $minor = self::checkedAdd($minor, -self::toMinor($value));
        }

        return self::fromMinor($minor);
    }

    public static function multiplyByInteger(int|string|null $value, int $quantity): string
    {
        $minor = self::toMinor($value);

        if ($quantity < 0 || ($quantity > 0 && abs($minor) > intdiv(PHP_INT_MAX, $quantity))) {
            throw new OverflowException('Monetary multiplication exceeds the supported minor-unit range.');
        }

        return self::fromMinor($minor * $quantity);
    }

    public static function toMinor(int|float|string|null $value): int
    {
        if ($value === null || $value === '') {
            return 0;
        }

        if (is_float($value)) {
            $value = number_format($value, 2, '.', '');
        }
        $value = trim((string) $value);

        if (! preg_match('/^-?\d+(?:\.\d{1,2})?$/', $value)) {
            throw new InvalidArgumentException("Invalid monetary value [{$value}]. Expected at most two decimal places.");
        }
        $negative = str_starts_with($value, '-');
        $unsigned = ltrim($value, '-');
        [$whole, $fraction] = array_pad(explode('.', $unsigned, 2), 2, '');
        $fraction = str_pad($fraction, 2, '0');
        $digits = ltrim($whole . $fraction, '0');
        $digits = $digits === '' ? '0' : $digits;
        $maximum = (string) PHP_INT_MAX;

        if (strlen($digits) > strlen($maximum) || strlen($digits) === strlen($maximum) && strcmp($digits, $maximum) > 0) {
            throw new OverflowException('Monetary value exceeds the supported minor-unit range.');
        }
        $minor = (int) $digits;

        return $negative ? -$minor : $minor;
    }

    /** Exact half-up percentage using basis points without multiplying the full balance. */
    public static function percentageOf(int|float|string|null $amount, int|float|string|null $percentage): string
    {
        $minor = self::toMinor($amount);
        $basisPoints = self::toMinor($percentage);

        if ($minor < 0 || $basisPoints < 0 || $basisPoints > 10000) {
            throw new InvalidArgumentException('A nonnegative amount and percentage between 0 and 100 are required.');
        }
        $whole = intdiv($minor, 10000) * $basisPoints;
        $fraction = intdiv(($minor % 10000) * $basisPoints + 5000, 10000);

        return self::fromMinor(self::checkedAdd($whole, $fraction));
    }

    public static function percentageRatio(int|float|string|null $part, int|float|string|null $whole): string
    {
        $denominator = self::toMinor($whole);

        if ($denominator <= 0) {
            return '0.00';
        }

        return (string) BigDecimal::of((string) self::toMinor($part))->multipliedBy(100)->dividedBy((string) $denominator, 2, RoundingMode::HalfUp);
    }

    public static function fromMinor(int $minor): string
    {
        if ($minor === PHP_INT_MIN) {
            throw new OverflowException('Monetary value exceeds the supported minor-unit range.');
        }
        $negative = $minor < 0;
        $minor = abs($minor);
        $value = sprintf('%d.%02d', intdiv($minor, 100), $minor % 100);

        return $negative ? '-' . $value : $value;
    }

    public static function numberToIndianFormat(int|float|string|null $number, ?int $precision = null): string
    {
        if ((is_int($number) || is_string($number)) && preg_match('/^-?\d+(?:\.\d{1,2})?$/D', (string) $number) && ($precision === null || $precision === 2)) {
            $normalized = self::normalize($number);
            $negative = str_starts_with($normalized, '-');
            [$whole, $fraction] = explode('.', ltrim($normalized, '-'));
            $last = substr($whole, -3);
            $rest = substr($whole, 0, -3);
            $formatted = ($rest !== '' ? preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $rest) . ',' : '') . $last;
            $fraction = $precision === null ? rtrim($fraction, '0') : $fraction;

            return ($negative ? '-' : '') . $formatted . ($fraction !== '' ? '.' . $fraction : '');
        }

        if (! is_numeric($number)) {
            return '0';
        }
        $number = (string) BigDecimal::of((string) $number)->toScale($precision === null ? 2 : max(0, $precision), RoundingMode::HalfUp);

        if ($precision === null) {
            $number = rtrim(rtrim($number, '0'), '.');
        }
        $isNegative = str_starts_with($number, '-');

        if ($isNegative) {
            $number = substr($number, 1);
        }
        [$integerPart, $fraction] = array_pad(explode('.', $number, 2), 2, null);
        $lastThreeDigits = substr($integerPart, -3);
        $remainingDigits = substr($integerPart, 0, -3);

        if ($remainingDigits !== '') {
            $remainingDigits = preg_replace('/\B(?=(\d{2})+(?!\d))/', ',', $remainingDigits) ?? $remainingDigits;
            $formattedNumber = $remainingDigits . ',' . $lastThreeDigits;
        } else {
            $formattedNumber = $lastThreeDigits;
        }
        $decimalPart = $fraction !== null ? '.' . $fraction : '';

        return ($isNegative ? '-' : '') . $formattedNumber . $decimalPart;
    }

    public static function numberToStandardFormat(int|float|string|null $number, int $precision = 2): string
    {
        $number = (string) BigDecimal::of((string) ($number ?? 0))->toScale(max(0, $precision), RoundingMode::HalfUp);
        $negative = str_starts_with($number, '-');
        [$whole, $fraction] = array_pad(explode('.', ltrim($number, '-'), 2), 2, '');
        $whole = preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', $whole);

        return ($negative ? '-' : '') . $whole . ($fraction !== '' ? '.' . $fraction : '');
    }

    public static function formatCurrency(int|float|string|null $number, ?int $precision = 2, ?string $symbol = null): string
    {
        return ($symbol ?? self::getCurrencySymbol()) . self::numberToIndianFormat($number, $precision);
    }

    public static function getCurrencySymbol(): string
    {
        return app(CurrencyContext::class)->symbol();
    }

    /**
     * Clear memoized currency symbols.
     *
     * Useful for long-running workers or whenever country configuration
     * changes during the same PHP process.
     */
    public static function clearCurrencySymbolCache(): void
    {
        /** @var CurrencyContext $context */
        $context = app(CurrencyContext::class);

        if (method_exists($context, 'forget')) {
            $context->forget();
        }
    }

    /**
     * @return array<int, array{
     *     value: int,
     *     count: int,
     *     amount: int,
     *     type: string
     * }>
     */
    public static function getDenominationsArray(string $type): array
    {
        return array_map(static fn (int $value): array => [
            'value' => $value,
            'count' => 0,
            'amount' => 0,
            'type' => $type,
        ], [
            500,
            200,
            100,
            50,
            20,
            10,
            5,
            2,
            1,
        ]);
    }

    private static function checkedAdd(int $left, int $right): int
    {
        if (($right > 0 && $left > PHP_INT_MAX - $right) || ($right < 0 && $left < -PHP_INT_MAX - $right)) {
            throw new OverflowException('Monetary arithmetic exceeds the supported minor-unit range.');
        }

        return $left + $right;
    }
}
