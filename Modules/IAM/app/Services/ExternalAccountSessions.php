<?php

declare(strict_types=1);

namespace Modules\IAM\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Modules\Base\Contracts\ExternalSessionAccess;
use Modules\IAM\Models\Permission;
use Modules\IAM\Models\Role;
use Modules\InCore\Models\Customer;
use Modules\InCore\Models\SubAgent;

class ExternalAccountSessions implements ExternalSessionAccess
{
    public const GUARDS = [
        'customer',
        'sub_agent',
    ];

    /**
     * @return Customer|SubAgent
     */
    public function current(string $guard, Authenticatable $actor): Model
    {
        $provider = config('auth.guards.' . $guard . '.provider');
        $class = config('auth.providers.' . $provider . '.model');
        abort_unless(in_array($guard, self::GUARDS, true) && tenancy()->initialized && tenant()?->is_active
            && $actor instanceof Model && $actor::class === $class
            && method_exists($actor, 'authorizationContextId') && $actor->authorizationContextId() === (string) tenant('id'), 403);

        /** @var Customer|SubAgent $actor */
        $fresh = $actor->newQuery()
            ->whereKey($actor->getKey())
            ->where('is_active', true)
            ->firstOrFail();
        abort_unless($fresh->authorizationContextId() === (string) tenant('id'), 403);

        return $fresh;
    }

    public function fingerprint(string $guard, Authenticatable $actor): string
    {
        $fresh = $this->current($guard, $actor);

        /** @var Collection<int, Role> $roles */
        $roles = $fresh->roles()
            ->with(['permissions' => fn ($query) => $query->select('permissions.id', 'permissions.name', 'permissions.guard_name')->orderBy('permissions.id')->limit(2001)])
            ->orderBy('id')
            ->limit(101)
            ->get();

        /** @var Collection<int, Permission> $permissions */
        $permissions = $fresh->permissions()
            ->orderBy('id')
            ->limit(2001)
            ->get(['id', 'name', 'guard_name']);
        abort_if($roles->count() > 100 || $permissions->count() > 2000, 403);
        abort_if($roles->sum(fn (Role $role): int => $role->permissions->count()) > 2000, 403);
        abort_unless(filled(config('app.key')), 503);
        $grants = $roles->map(fn (Role $role): array => [
            $role->getKey(),
            $role->guard_name,
            $role->authorization_version,
            $role->permissions->sortBy('id')
                ->map(fn (Permission $permission): array => [$permission->id, $permission->name, $permission->guard_name])
                ->values()
                ->all(),
        ])->all();

        return hash_hmac('sha256', json_encode([
            $guard,
            (string) tenant('id'),
            $fresh::class,
            $fresh->getKey(),
            $fresh->external_session_version,
            $fresh->getAuthPassword(),
            $fresh->getRawOriginal('email_hash'),
            $grants,
            $permissions->map(fn (Permission $permission): array => [$permission->id, $permission->name, $permission->guard_name])
                ->all(),
        ], JSON_THROW_ON_ERROR), (string) config('app.key'));
    }

    public function stamp(Request $request, string $guard, Authenticatable $actor): void
    {
        $request->session()->put($this->key($guard), $this->fingerprint($guard, $actor));
    }

    public function valid(Request $request, string $guard, Authenticatable $actor): bool
    {
        $saved = $request->session()->get($this->key($guard));

        return is_string($saved) && hash_equals($saved, $this->fingerprint($guard, $actor));
    }

    private function key(string $guard): string
    {
        return 'external_account_session.' . hash('sha256', (string) tenant('id') . ':' . $guard);
    }
}
