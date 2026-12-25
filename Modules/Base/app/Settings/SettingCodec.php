<?php

declare(strict_types=1);

namespace Modules\Base\Settings;

use BackedEnum;
use DateTimeImmutable;
use DateTimeInterface;
use InvalidArgumentException;
use ReflectionClass;
use ReflectionEnum;
use UnitEnum;

class SettingCodec
{
    public function encode(mixed $value, string $type): string
    {
        if ($value instanceof BackedEnum) {
            $value = $value->value;
        } elseif ($value instanceof UnitEnum) {
            $value = $value->name;
        } elseif ($value instanceof DateTimeInterface) {
            $value = $value->format($type === 'date' ? 'Y-m-d' : DATE_ATOM);
        }

        return json_encode($value, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
    }

    public function decode(string $value, string $type, ?string $class = null): mixed
    {
        $value = json_decode($value, true, 512, JSON_THROW_ON_ERROR);

        if ($value === null) {
            return null;
        }

        return match ($type) {
            'string' => is_string($value) ? $value : throw new InvalidArgumentException('Expected string setting.'),
            'integer', 'int' => $this->integer($value),
            'float' => is_numeric($value) ? (float) $value : throw new InvalidArgumentException('Expected numeric setting.'),
            'decimal' => preg_match('/^-?\d+(?:\.\d+)?$/D', (string) $value) ? (string) $value : throw new InvalidArgumentException('Expected decimal setting.'),
            'boolean', 'bool' => is_bool($value) ? $value : throw new InvalidArgumentException('Expected boolean setting.'),
            'array' => is_array($value) ? $value : throw new InvalidArgumentException('Expected array setting.'),
            'json' => $value,
            'date', 'datetime' => $this->date($value, $class, $type),
            'enum' => $this->enum($value, $class),
            default => throw new InvalidArgumentException("Unsupported setting type [{$type}]."),
        };
    }

    private function date(mixed $value, ?string $class, string $type): DateTimeInterface
    {
        $pattern = $type === 'date' ? '/^\d{4}-\d{2}-\d{2}$/D' : '/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}(?::\d{2}(?:\.\d+)?)?(?:Z|[+-]\d{2}:?\d{2})?$/D';

        if (! is_string($value) || ! preg_match($pattern, $value)) {
            throw new InvalidArgumentException('Expected an ISO date or datetime setting.');
        }
        $result = $class && ! (new ReflectionClass($class))->isInterface() ? new $class($value) : new DateTimeImmutable($value);
        $errors = DateTimeImmutable::getLastErrors();

        if ($errors && ($errors['warning_count'] || $errors['error_count'])) {
            throw new InvalidArgumentException('Invalid calendar date setting.');
        }

        return $result;
    }

    private function integer(mixed $value): int
    {
        if (is_int($value)) {
            return $value;
        }

        if (is_string($value) && preg_match('/^-?\d+$/D', $value) && filter_var($value, FILTER_VALIDATE_INT) !== false) {
            return (int) $value;
        }

        throw new InvalidArgumentException('Expected integer setting.');
    }

    private function enum(mixed $value, ?string $class): UnitEnum
    {
        if (! $class || ! enum_exists($class)) {
            throw new InvalidArgumentException('An enum class is required.');
        }

        if (is_subclass_of($class, BackedEnum::class)) {
            return $class::from((new ReflectionEnum($class))
                ->getBackingType()->getName() === 'int' ? $this->integer($value) : $value);
        }

        foreach ($class::cases() as $case) {
            if ($case->name === $value) {
                return $case;
            }
        }

        throw new InvalidArgumentException('Invalid enum setting value.');
    }
}
