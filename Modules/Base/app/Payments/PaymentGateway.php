<?php

declare(strict_types=1);

namespace Modules\Base\Payments;

interface PaymentGateway
{
    public function createOrder(int $amount, string $currency = 'INR', array $notes = []): array;

    public function verifyWebhook(string $body, string $signature): bool;
}
