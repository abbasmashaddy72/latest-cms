<?php

declare(strict_types=1);

namespace Modules\IAM\Authorization;

use Modules\IAM\Models\CentralUser;
use Modules\IAM\Models\TenantUser;
use Modules\Security\Contracts\ImpersonationBroker;
use Modules\Security\Services\ActiveImpersonation;
use Modules\Base\Contracts\ModuleAccess;
use Modules\Tenant\Services\TenantContext;

/** Authorize tenant inspection against the central operator, not the impersonated user. */
class ImpersonationInspectorAccess
{
    public function allows(): bool
    {
        $lease = app(ActiveImpersonation::class)->current();
        $subject = auth('tenant')->user();

        if (! $lease || ! $subject instanceof TenantUser
            || ! app(ModuleAccess::class)->decide('iam')->allowed()
            || ! app(ActorBoundary::class)->allows($subject)) {
            return false;
        }

        // Recheck the operator's impersonation grant: a revoked lease cannot
        // retain inspector access even if its session ID has not expired.
        if (! app(ImpersonationBroker::class)->authorized(
            (string) $lease->actor_key,
            (string) $lease->tenant_key,
            (string) $lease->subject_key,
            (string) $lease->redirect_url,
        )) {
            return false;
        }

        // Inspect authorization and the shared page permission belong to the
        // CENTRAL operator. The impersonated tenant subject must not provide
        // either grant or bypass the active lease checks.
        return app(TenantContext::class)->central(function () use ($lease): bool {
            $operator = CentralUser::query()
                ->whereKey($lease->actor_key)
                ->where('is_active', true)
                ->first();

            return $operator instanceof CentralUser
                && app(ActorBoundary::class)->allows($operator)
                && $operator->can('inspect_authorization')
                && $operator->can('page_AuthorizationInspector');
        });
    }
}
