<?php

declare(strict_types=1);

namespace Modules\Security\Services;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Modules\IAM\Models\CentralUser;
use Modules\IAM\Models\TenantUser;
use Modules\Security\Contracts\ImpersonationBroker;
use Modules\Security\Diagnostics\AccessDenialLogger;
use Modules\Tenant\Models\Domain;
use Modules\Tenant\Models\Tenant;
use Modules\Tenant\Services\TenantContext;

class StanclImpersonationBroker implements ImpersonationBroker
{
    public function authorized(string $actorId, string $tenantId, string $subjectId, string $redirect): bool
    {
        $parts = parse_url($redirect);

        if (! $parts || ($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])) {
            return $this->deny('impersonation_invalid_redirect');
        }

        return app(TenantContext::class)->central(function () use ($actorId, $tenantId, $subjectId, $parts): bool {
            $actor = CentralUser::find($actorId);
            $tenant = Tenant::find($tenantId);

            if (! $actor || ! $tenant || ! $tenant->is_active || ! $tenant->isProvisioned() || ! $actor->getAttribute('is_active')) {
                return $this->deny('impersonation_actor_or_tenant_inactive');
            }

            if (! Gate::forUser($actor)->allows('impersonate', $tenant)) {
                return $this->deny('impersonation_actor_permission_denied');
            }

            $domain = $tenant->domains()->where('domain', $parts['host'] ?? '')->first();

            if (! $domain instanceof Domain || ! $domain->allowsImpersonation()) {
                return $this->deny('impersonation_domain_not_registered');
            }

            if (! $tenant->run(fn (): bool => TenantUser::whereKey($subjectId)->where('is_active', true)->exists())) {
                return $this->deny('impersonation_subject_inactive');
            }

            return true;
        });
    }

    public function consume(string $tenantId, string $subjectId): void
    {
        app(TenantContext::class)->assert($tenantId);
        // Set before loginUsingId(), which synchronously dispatches Login.
        request()->attributes->set('insure360.impersonation_login', true);

        try {
            abort_unless(Auth::guard('tenant')->loginUsingId($subjectId), 403);
        } finally {
            request()->attributes->remove('insure360.impersonation_login');
        }
    }

    private function deny(string $reason): bool
    {
        // Diagnostic reason only: no one-time token or sensitive URL is logged.
        AccessDenialLogger::reason(request(), $reason);

        return false;
    }
}
