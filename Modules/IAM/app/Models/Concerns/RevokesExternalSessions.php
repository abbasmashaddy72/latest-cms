<?php

declare(strict_types=1);

namespace Modules\IAM\Models\Concerns;

use Closure;
use Illuminate\Support\Str;

trait RevokesExternalSessions
{
    private bool $externalGrantMutation = false;

    public function assignRole(...$roles): static
    {
        return $this->revokeSessionsForGrant(fn () => $this->assignExternalRole(...$roles));
    }

    public function syncRoles(...$roles): static
    {
        return $this->revokeSessionsForGrant(fn () => $this->syncExternalRoles(...$roles));
    }

    public function removeRole(...$roles): static
    {
        return $this->revokeSessionsForGrant(fn () => $this->removeExternalRole(...$roles));
    }

    public function givePermissionTo(...$permissions): static
    {
        return $this->revokeSessionsForGrant(fn () => $this->giveExternalPermission(...$permissions));
    }

    public function syncPermissions(...$permissions): static
    {
        return $this->revokeSessionsForGrant(fn () => $this->syncExternalPermissions(...$permissions));
    }

    public function revokePermissionTo($permission): static
    {
        return $this->revokeSessionsForGrant(fn () => $this->revokeExternalPermission($permission));
    }

    protected static function bootRevokesExternalSessions(): void
    {
        static::saving(function ($model): void {
            if (! $model->exists || $model->isDirty(['password', 'email', 'is_active', 'deleted_at'])) {
                $model->external_session_version = (string) Str::uuid();

                if ($model->exists) {
                    $model->remember_token = Str::random(60);
                }
            }
        });
        static::deleting(function ($model): void {
            $model->newQuery()
                ->whereKey($model->getKey())
                ->update([
                    'external_session_version' => (string) Str::uuid(),
                    'remember_token' => Str::random(60),
                ]);
        });
    }

    private function revokeSessionsForGrant(Closure $mutation): static
    {
        if ($this->externalGrantMutation) {
            return $mutation();
        }
        abort_unless($this->exists && tenancy()->initialized && $this->authorizationContextId() === (string) tenant('id'), 403);

        return $this->getConnection()->transaction(function () use ($mutation): static {
            $this->newQuery()
                ->whereKey($this->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            $this->externalGrantMutation = true;

            try {
                $result = $mutation();
                $version = (string) Str::uuid();
                $remember = Str::random(60);
                $this->newQuery()->whereKey($this->getKey())->update(['external_session_version' => $version, 'remember_token' => $remember]);
                $this->forceFill(['external_session_version' => $version, 'remember_token' => $remember]);
                $this->syncOriginalAttributes(['external_session_version', 'remember_token']);
                $this->unsetRelation('roles')->unsetRelation('permissions');

                return $result;
            } finally {
                $this->externalGrantMutation = false;
            }
        }, 3);
    }
}
