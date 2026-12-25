<?php

declare(strict_types=1);

namespace Modules\IAM\Authorization;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Modules\IAM\Models\BaseUser;
use Modules\IAM\Models\CentralUser;
use Modules\IAM\Models\TenantUser;
use Modules\Tenant\Services\TenantContext;
use Spatie\Permission\Models\Role;

class ActorBoundary
{
    /** @var array<string, array{at: int|float, active: bool}> */
    private array $recentActorChecks = [];

    /** Invalidate checks after in-process user account changes. */
    public function forgetActor(BaseUser $actor): void
    {
        $this->recentActorChecks = [];
    }

    public function allows(?Authenticatable $actor, ?Model $record = null): bool
    {
        if (! $actor instanceof BaseUser || ! $actor->exists || ! $actor->is_active) {
            return false;
        }
        $tenantId = app(TenantContext::class)->id();

        if ($tenantId === null ? ! $actor instanceof CentralUser : ! $actor instanceof TenantUser || $actor->authorizationTenantId() !== $tenantId) {
            return false;
        }

        if (! $this->activeInDatabase($actor, $tenantId)) {
            return false;
        }

        if ($record && $record->getConnection()->getName() !== $actor->getConnection()->getName()) {
            return false;
        }

        if ($record instanceof BaseUser && $record->exists && ($tenantId === null ? ! $record instanceof CentralUser : ! $record instanceof TenantUser || $record->authorizationTenantId() !== $tenantId)) {
            return false;
        }

        if ($tenantId !== null && $record instanceof Role && $record->exists && ! method_exists($record, 'authorizationContextId')) {
            return false;
        }

        if ($record && $record->exists && method_exists($record, 'authorizationContextId') && $record->authorizationContextId() !== $tenantId) {
            return false;
        }

        return true;
    }

    private function activeInDatabase(BaseUser $actor, ?string $tenantId): bool
    {
        // Mutating requests and background work must verify the actor live.
        if (app()->runningInConsole() || ! app()->bound('request') || ! request()->isMethod('GET')) {
            return $actor->newQuery()->whereKey($actor->getKey())->where('is_active', true)->exists();
        }

        $key = implode('|', [
            (string) ($tenantId ?? 'central'),
            $actor::class,
            (string) $actor->getConnection()->getName(),
            (string) $actor->getKey(),
        ]);

        $now = hrtime(true);
        $cached = $this->recentActorChecks[$key] ?? null;

        if ($cached !== null && $now - $cached['at'] < 250_000_000) {
            return $cached['active'];
        }

        $active = $actor->newQuery()->whereKey($actor->getKey())->where('is_active', true)->exists();

        if (count($this->recentActorChecks) >= 32) {
            $this->recentActorChecks = [];
        }
        $this->recentActorChecks[$key] = ['at' => $now, 'active' => $active];

        return $active;
    }
}
