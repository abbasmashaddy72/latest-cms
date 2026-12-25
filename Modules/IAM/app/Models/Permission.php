<?php

declare(strict_types=1);

namespace Modules\IAM\Models;

use Modules\Base\Models\Concerns\CapturesAuthorizationContext;

class Permission extends \Spatie\Permission\Models\Permission
{
    use CapturesAuthorizationContext;
}
