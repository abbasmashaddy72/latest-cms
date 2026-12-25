<?php

namespace Modules\Base\Contracts;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;

interface ExternalSessionAccess
{
    public function valid(Request $request, string $guard, Authenticatable $actor): bool;
}
