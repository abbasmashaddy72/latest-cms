<?php

declare(strict_types=1);

namespace Modules\IAM\Authorization;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Modules\IAM\DTOs\AuthorizationDecision;
use Modules\IAM\Models\BaseUser;
use Modules\Base\Contracts\ModuleAccess;
use Modules\Tenant\Services\TenantContext;

class AuthorizationEvaluator
{
    /** @param list<string> $permissions */
    public function decide(?Authenticatable $actor, string $module, string $capability, array $permissions, ?Model $record = null, bool $inScope = false, string $relationship = 'unresolved'): AuthorizationDecision
    {
        $tenantId = app(TenantContext::class)->id();
        $policy = $record ? Gate::getPolicyFor($record) : null;
        $available = app(ModuleAccess::class)->decide($module)->allowed();
        $registered = app(GrantManager::class)->validPermissions();
        $permission = null;
        $reason = 'actor_context_denied';

        if ($actor instanceof BaseUser && app(ActorBoundary::class)->allows($actor, $record)) {
            foreach ($permissions as $candidate) {
                if (in_array($candidate, $registered, true) && $actor->can($candidate)) {
                    $permission = $candidate;

                    break;
                }
            }
            $reason = ! $available ? 'module_unavailable' : (! $permission ? 'capability_denied' : ($record && ! $inScope ? 'record_scope_denied' : 'allowed'));
        }
        $department = $record?->hasAttribute('department_id') ? $record->getAttribute('department_id') : null;

        return new AuthorizationDecision($reason === 'allowed', $capability, $permission, $policy ? $policy::class : null, $relationship, $tenantId, $available, $reason, $department === null ? null : (int) $department);
    }
}
