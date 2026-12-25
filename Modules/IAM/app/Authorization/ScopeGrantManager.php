<?php

declare(strict_types=1);

namespace Modules\IAM\Authorization;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Validation\ValidationException;
use Modules\Base\Contracts\SensitiveOperationAudit;
use Modules\IAM\Contracts\HierarchyProvider;
use Modules\IAM\Models\AuthorizationScope;
use Modules\IAM\Models\TenantUser;
use Modules\Tenant\Services\ModuleManager;

class ScopeGrantManager
{
    /** @param list<int> $departments */
    public function assign(Authenticatable $actor, int $subjectId, string $resource, RecordScope $scope, array $departments = [], ?int $branchId = null): AuthorizationScope
    {
        abort_unless(app(ActorBoundary::class)->allows($actor) && app(ModuleManager::class)->isAvailable('iam'), 403);
        $actor->unsetRelation('roles')->unsetRelation('permissions');
        abort_unless(tenancy()->initialized && app(ActorBoundary::class)->allows($actor) && $actor->can('assign_scope_user') && $actor->can('scope_all_records'), 403);
        abort_unless(TenantUser::query()->whereKey($subjectId)->where('is_active', true)->exists(), 403);

        if (! preg_match('/^[a-z][a-z0-9_.:]{0,119}$/D', $resource) || count($departments) > 1000) {
            throw ValidationException::withMessages(['scope' => 'A registered bounded record scope is required.']);
        }
        abort_unless(in_array('view_' . $resource, app(GrantManager::class)->validPermissions(), true), 403);
        $snapshot = app()->bound(HierarchyProvider::class) ? app(HierarchyProvider::class)->snapshot() : null;
        abort_unless($snapshot && $snapshot->tenantId === (string) tenant()->getTenantKey() && ! array_diff($departments, array_keys($snapshot->departments)), 403);

        if ($scope === RecordScope::Branch) {
            abort_unless($branchId !== null && in_array($branchId, array_column($snapshot->memberships, 'branch'), true), 403);
        }
        $subject = TenantUser::findOrFail($subjectId);

        return $subject->getConnection()
            ->transaction(function () use ($subject, $subjectId, $resource, $scope, $departments, $branchId): AuthorizationScope {
                $audit = app(SensitiveOperationAudit::class);
                $receipt = $audit->before('permission.scope', $subject, [
                    'resource' => $resource,
                    'scope' => $scope->value,
                ]);
                $grant = AuthorizationScope::updateOrCreate([
                    'user_id' => $subjectId,
                    'resource_key' => $resource,
                ], [
                    'scope' => $scope,
                    'department_ids' => array_values(array_unique($departments)),
                    'branch_id' => $branchId,
                ]);
                $audit->completed('permission.scope', $subject, $receipt);

                return $grant;
            });
    }
}
