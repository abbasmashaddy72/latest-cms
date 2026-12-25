<?php

namespace Modules\Base\Support;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Modules\Base\Contracts\ExternalSessionAccess;

class DenyExternalSessionAccess implements ExternalSessionAccess
{
    public function valid(Request $request, string $guard, Authenticatable $actor): bool
    {
        return false;
    }
}
