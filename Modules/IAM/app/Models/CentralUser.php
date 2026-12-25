<?php

declare(strict_types=1);

namespace Modules\IAM\Models;

use Stancl\Tenancy\Database\Concerns\CentralConnection;

class CentralUser extends BaseUser
{
    use CentralConnection;

    protected string $guard_name = 'web';
}
