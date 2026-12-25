<?php

declare(strict_types=1);

namespace Modules\Security\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Modules\Base\Contracts\ContextProvider;
use Modules\Security\Contracts\ImpersonationBroker;
use Modules\Security\Contracts\ImpersonationGateway;
use Modules\Security\Diagnostics\AccessDenialLogger;
use Modules\Security\Models\ImpersonationSession;
use Symfony\Component\HttpFoundation\Response;

class ImpersonationProtection
{
    public function handle(Request $request, Closure $next): Response
    {
        // A new impersonation token has its own one-time, tenant-bound checks
        // in ImpersonationService::redeem(). An older session's lease must not
        // reject a new authorized redemption before those checks execute.
        // All panel and other tenant routes retain the existing lease checks.
        if ($request->routeIs('impersonate')) {
            return $next($request);
        }

        $id = $request->hasSession() ? $request->session()->get('security.impersonation') : null;

        if ($id) {
            $lease = ImpersonationSession::findOrFail($id);

            if ($lease->tenant_key !== app(ContextProvider::class)->current()->tenantId) {
                AccessDenialLogger::reason($request, 'impersonation_tenant_mismatch');
                abort(403);
            }

            if ($lease->ended_at || (int) $lease->active_until_epoch <= now()->timestamp || ! app(ImpersonationBroker::class)->authorized($lease->actor_key, $lease->tenant_key, $lease->subject_key, $lease->redirect_url)) {
                $reason = $lease->ended_at ? 'impersonation_ended' : ((int) $lease->active_until_epoch <= now()->timestamp ? 'impersonation_expired' : 'impersonation_revoked');
                AccessDenialLogger::reason($request, $reason);
                app(ImpersonationGateway::class)->end($request, 'expired');
                Auth::guard('tenant')->logout();
                abort(403);
            }
        }

        return $next($request);
    }
}
