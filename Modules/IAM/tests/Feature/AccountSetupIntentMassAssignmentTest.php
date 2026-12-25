<?php

declare(strict_types=1);

namespace Modules\IAM\Tests\Feature;

use Modules\IAM\Models\AccountSetupIntent;
use Tests\TestCase;

class AccountSetupIntentMassAssignmentTest extends TestCase
{
    public function test_account_morph_columns_are_accepted_when_a_setup_intent_is_created(): void
    {
        $intent = new AccountSetupIntent;
        $intent->fill([
            'account_type' => 'Modules\IAM\Models\TenantUser',
            'account_id' => 1,
            'panel_id' => 'insure360',
            'broker' => 'tenant_users',
        ]);

        self::assertTrue($intent->isFillable('account_type'));
        self::assertTrue($intent->isFillable('account_id'));
        self::assertSame('Modules\IAM\Models\TenantUser', $intent->getAttribute('account_type'));
        self::assertSame(1, $intent->getAttribute('account_id'));
    }
}
