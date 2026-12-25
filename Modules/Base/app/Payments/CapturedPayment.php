<?php

declare(strict_types=1);

namespace Modules\Base\Payments;

use Modules\Base\ValueObjects\Money;

readonly class CapturedPayment
{
    public function __construct(public string $orderId, public string $paymentId, public int $amount, public string $currency) {}

    public function money(): Money
    {
        return new Money($this->amount, $this->currency);
    }
}
