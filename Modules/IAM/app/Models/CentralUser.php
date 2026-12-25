<?php

declare(strict_types=1);

namespace Modules\IAM\Models;


class CentralUser extends BaseUser
{

    protected string $guard_name = 'web';
}
