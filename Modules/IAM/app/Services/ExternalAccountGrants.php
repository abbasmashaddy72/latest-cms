<?php

declare(strict_types=1);

namespace Modules\IAM\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Modules\Base\Contracts\SensitiveOperationAudit;
use Modules\IAM\Authorization\ActorBoundary;
use Modules\IAM\Contracts\ExternalGrantPolicy;
use Modules\IAM\Models\TenantUser;

class ExternalAccountGrants
{
    public function allowed(Model&Authenticatable $account): bool
    {
        $actor = auth('tenant')->user();
        $guard = $this->guard($account);

        return $guard !== null && $actor instanceof TenantUser
            && app(ActorBoundary::class)->allows($actor, $account)
            && $actor->fresh()?->can('manage_external_access')
            && Gate::forUser($actor->fresh())->allows('update', $account)
            && app(ExternalGrantPolicy::class)->permissions($guard) !== [];
    }

    public function formData(Model&Authenticatable $account): array
    {
        abort_unless($this->allowed($account), 403);
        $current = $account->fresh();
        abort_unless($current !== null, 404);
        $allowed = app(ExternalGrantPolicy::class)->permissions($this->guard($account));

        return [
            'permissions' => $current
                ->permissions()
                ->whereIn('name', $allowed)
                ->orderBy('name')
                ->pluck('name')
                ->all(),
            'remove_inherited_roles' => false,
            'reason' => '',
        ];
    }

    public function options(Model&Authenticatable $account): array
    {
        abort_unless($this->allowed($account), 403);
        $names = app(ExternalGrantPolicy::class)->permissions($this->guard($account));
        sort($names);

        return array_combine($names, $names);
    }

    public function save(Model&Authenticatable $account, array $data): void
    {
        $account->getConnection()->transaction(function () use ($account, $data): void {
            abort_unless($this->allowed($account), 403);
            $current = $account->newQuery()
                ->whereKey($account->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            abort_unless($this->allowed($current), 403);
            $guard = $this->guard($current);
            $names = app(ExternalGrantPolicy::class)->permissions($guard);
            $data = validator($data, [
                'permissions' => 'present|array|max:2000',
                'permissions.*' => ['required', 'string', 'distinct', Rule::in($names)],
                'remove_inherited_roles' => 'required|boolean',
                'reason' => 'required|string|min:15|max:2000',
            ])->validate();
            $model = config('permission.models.permission');

            foreach ($data['permissions'] as $name) {
                $model::firstOrCreate(['name' => $name, 'guard_name' => $guard]);
            }
            $audit = app(SensitiveOperationAudit::class);
            $receipt = $audit->before(
                'iam.external_access_changed',
                $current,
                [
                    'guard' => $guard,
                    'permissions' => $data['permissions'],
                    'remove_inherited_roles' => $data['remove_inherited_roles'],
                    'reason' => $data['reason'],
                ]
            );

            if ($data['remove_inherited_roles']) {
                $current->syncRoles([]);
            }
            $current->syncPermissions($data['permissions']);
            $audit->completed('iam.external_access_changed', $current, $receipt);
        }, 3);
    }

    private function guard(Model&Authenticatable $account): ?string
    {
        if (! tenancy()->initialized || ! tenant()?->is_active || ! method_exists($account, 'authorizationContextId')
            || $account->authorizationContextId() !== (string) tenant('id')) {
            return null;
        }

        foreach (ExternalAccountSessions::GUARDS as $guard) {
            $provider = config('auth.guards.' . $guard . '.provider');

            if ($account::class === config('auth.providers.' . $provider . '.model')) {
                return $guard;
            }
        }

        return null;
    }
}
