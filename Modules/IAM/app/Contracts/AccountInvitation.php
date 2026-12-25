<?php

declare(strict_types=1);

namespace Modules\IAM\Contracts;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\CanResetPassword;

interface AccountInvitation
{
    public function sendInvitation(Authenticatable&CanResetPassword $user, string $panelId, string $broker): void;
}
