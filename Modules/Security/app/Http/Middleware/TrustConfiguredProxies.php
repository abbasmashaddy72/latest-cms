<?php

declare(strict_types=1);

namespace Modules\Security\Http\Middleware;

use Closure;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;

class TrustConfiguredProxies extends TrustProxies
{
    public function handle(Request $request, Closure $next)
    {
        $this->proxies = config('security.trusted_proxies', []);

        return parent::handle($request, $next);
    }
}
