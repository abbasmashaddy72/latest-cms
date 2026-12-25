<?php

declare(strict_types=1);

namespace Modules\Security\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Security\Diagnostics\AccessDenialLogger;
use Symfony\Component\HttpFoundation\Response;

/** Termination runs even when the exception handler generated the final response. */
class TraceAccessResponses
{
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        AccessDenialLogger::response($request, $response);
    }
}
