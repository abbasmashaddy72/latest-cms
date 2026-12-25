<?php

declare(strict_types=1);

namespace Modules\IAM\Authorization;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Modules\IAM\Contracts\AuthorizationInspector;
use Modules\IAM\Models\BaseUser;
use Modules\Tenant\Services\ModuleManager;
use ReflectionClass;

class PolicyInspector implements AuthorizationInspector
{
    private const ABILITIES = [
        'view',
        'update',
        'delete',
        'assign',
        'release',
        'move',
        'restore',
        'replicate',
    ];

    public function canInspect(): bool
    {
        // An impersonated session is controlled by the central operator's
        // inspector grant. Ordinary tenant inspector callers keep their
        // existing tenant authorization checks.
        if (tenancy()->initialized && request()->hasSession()
            && request()->session()->has('security.impersonation')) {
            return app(ImpersonationInspectorAccess::class)->allows();
        }

        $actor = auth(tenancy()->initialized ? 'tenant' : 'web')->user();

        if (! app(ModuleManager::class)->isAvailable('iam') || ! app(ActorBoundary::class)->allows($actor)) {
            return false;
        }
        $actor->unsetRelation('roles')->unsetRelation('permissions');

        return $actor->can('inspect_authorization');
    }

    public function resources(): array
    {
        $operator = $this->operator();
        $resources = [];

        foreach (Gate::policies() as $model => $policy) {
            if (is_subclass_of($model, Model::class) && ! (new ReflectionClass($model))->isAbstract() && (new $model)->getConnection()->getName() === $operator->getConnection()->getName()) {
                $resources[$model] = Str::headline(class_basename($model));
            }
        }
        asort($resources);

        return $resources;
    }

    public function inspect(string $resource, string|int $recordId, string $ability, string|int $actorId): array
    {
        $operator = $this->operator();
        abort_unless(isset($this->resources()[$resource]) && in_array($ability, self::ABILITIES, true) && trim((string) $recordId) !== '' && trim((string) $actorId) !== '', 422);
        $record = (new $resource)->newQuery()->findOrFail($recordId);
        abort_unless(app(ActorBoundary::class)->allows($operator, $record), 403);
        Gate::forUser($operator)->authorize('view', $record);
        $actor = $operator->newQuery()
            ->whereKey($actorId)
            ->where('is_active', true)
            ->firstOrFail();
        abort_unless(app(ActorBoundary::class)->allows($actor, $record), 403);
        $actor->unsetRelation('roles')->unsetRelation('permissions');
        $policy = Gate::getPolicyFor($record);
        $gate = Gate::forUser($actor)->inspect($ability, $record);

        if ($policy && method_exists($policy, 'decision')) {
            $scope = $policy->decision($actor, $ability, $record)->toArray();

            return [
                ...$scope,
                'allowed' => $gate->allowed(),
                'scope_allowed' => $scope['allowed'] ?? null,
                'decision_consistent' => ($scope['allowed'] ?? null) === $gate->allowed(),
                'policy' => $policy::class,
                'gate_message' => $gate->message(),
                'actor_id' => $actor->getKey(),
                'record_id' => $record->getKey(),
                'basis' => 'Actual Laravel Gate result with IAM policy scope explanation',
            ];
        }
        $allowed = $gate->allowed();

        return [
            'allowed' => $allowed,
            'capability' => $ability,
            'permission' => null,
            'policy' => $policy ? $policy::class : null,
            'relationship' => 'unknown: policy has no structured decision adapter',
            'tenantId' => tenancy()->initialized ? (string) tenant('id') : null,
            'reason' => $allowed ? 'policy_allowed' : 'policy_denied',
            'actor_id' => $actor->getKey(),
            'record_id' => $record->getKey(),
            'basis' => 'Actual Laravel Gate result; detailed scope evidence remains unknown',
        ];
    }

    public function explain(Model $record, string $ability): array
    {
        $actor = $this->operator();
        abort_unless(app(ActorBoundary::class)->allows($actor, $record), 403);
        $policy = Gate::getPolicyFor($record);
        abort_unless($policy && method_exists($policy, 'decision') && in_array($ability, [
            'view',
            'update',
            'delete',
            'assign',
            'release',
            'move',
        ], true), 403);

        return $policy->decision($actor, $ability, $record)->toArray();
    }

    private function operator(): BaseUser
    {
        $actor = auth(tenancy()->initialized ? 'tenant' : 'web')->user();
        abort_unless($this->canInspect(), 403);

        return $actor;
    }
}
