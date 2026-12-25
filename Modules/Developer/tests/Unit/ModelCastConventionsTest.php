<?php

declare(strict_types=1);

namespace Modules\Developer\Tests\Unit;

use Modules\AI\Enums\AiCreditTransactionStatusEnum;
use Modules\AI\Models\AiCreditTransaction;
use Modules\IAM\Models\BaseUser;
use Tests\TestCase;

class ModelCastConventionsTest extends TestCase
{
    public function test_existing_enum_decimal_json_date_and_security_cast_contracts_remain_stable(): void
    {
        $transaction = (new AiCreditTransaction)->getCasts();
        self::assertSame(AiCreditTransactionStatusEnum::class, $transaction['status']);
        self::assertSame('decimal:2', $transaction['amount_paid']);
        self::assertSame('array', $transaction['payment_response']);
        self::assertSame('datetime', $transaction['expiry_date']);

        $user = (new class extends BaseUser {})->getCasts();
        self::assertSame('hashed', $user['password']);
        self::assertSame('boolean', $user['is_active']);
    }
}
