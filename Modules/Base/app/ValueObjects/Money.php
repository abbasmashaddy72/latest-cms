<?php

declare(strict_types=1);

namespace Modules\Base\ValueObjects;

use InvalidArgumentException;
use Modules\Base\Support\MoneyHelpers;

readonly class Money
{
    public function __construct(public int $minorUnits, public string $currency)
    {
        if (! preg_match('/^[A-Z]{3}$/D', $currency)) {
            throw new InvalidArgumentException('Money requires an uppercase ISO currency key.');
        }
    }

    public static function fromDecimal(int|float|string $value, string $currency): self
    {
        return new self(MoneyHelpers::toMinor($value), $currency);
    }

    public function decimal(): string
    {
        return MoneyHelpers::fromMinor($this->minorUnits);
    }

    public function plus(self $other): self
    {
        if ($other->currency !== $this->currency) {
            throw new InvalidArgumentException('Amounts in different currencies cannot be added.');
        }

        return self::fromDecimal(MoneyHelpers::add($this->decimal(), $other->decimal()), $this->currency);
    }
}
