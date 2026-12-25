<?php

declare(strict_types=1);

namespace Modules\Base\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Modules\Base\Models\Concerns\CapturesAuthorizationContext;
use Modules\Base\Models\Concerns\HasLifecycleHooks;

abstract class BaseAuthModel extends Authenticatable
{
    use CapturesAuthorizationContext;
    use HasLifecycleHooks;
}
