<?php

declare(strict_types=1);

namespace Modules\Base\Contracts;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;

interface PrivateMediaAccess
{
    public function allows(Authenticatable $actor, Model $record): bool;
}
