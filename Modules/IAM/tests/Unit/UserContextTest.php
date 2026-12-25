<?php

declare(strict_types=1);

namespace Modules\IAM\Tests\Unit;

use Modules\IAM\Models\CentralUser;
use Modules\IAM\Models\TenantUser;
use Modules\IAM\Support\UserContext;
use Tests\TestCase;

class UserContextTest extends TestCase
{
    public function test_central_context_uses_central_user_and_web_guard(): void
    {
        $this->assertSame('web', UserContext::guard());
        $this->assertSame(CentralUser::class, UserContext::model());
    }

    public function test_models_explicitly_use_users_table(): void
    {
        $this->assertSame('users', (new CentralUser)->getTable());
        $this->assertSame('users', (new TenantUser)->getTable());
    }
}
