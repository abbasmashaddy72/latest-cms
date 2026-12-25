<?php

declare(strict_types=1);

namespace Modules\IAM\Http\Middleware;

use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Modules\IAM\Services\ExternalAccountSessions;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class EnsureExternalAccountSession
{
    /**
     * Handle an incoming request.
     *
     * @param Closure(Request): (Response) $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $guard = Filament::getCurrentOrDefaultPanel()?->getAuthGuard();
        abort_unless(in_array($guard, ExternalAccountSessions::GUARDS, true), 403);
        $actor = auth($guard)->user();

        if ($actor !== null) {
            try {
                $valid = app(ExternalAccountSessions::class)->valid($request, $guard, $actor);
            } catch (Throwable) {
                $valid = false;
            }

            if (! $valid) {
                auth($guard)->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                if ($request->expectsJson() || $request->hasHeader('X-Livewire')) {
                    abort(401, 'Your account access changed. Sign in again.');
                }

                return new RedirectResponse(Filament::getLoginUrl());
            }
        }

        return $next($request);
    }
}
