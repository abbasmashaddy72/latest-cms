<?php

declare(strict_types=1);

namespace Modules\IAM\Models;

use BackedEnum;
use Filament\Models\Contracts\HasAvatar;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;
use Modules\Tenant\Models\TenantBranch;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\Permission\Models\Role as PermissionRole;

class TenantUser extends BaseUser implements HasAvatar, HasMedia
{
    use InteractsWithMedia;

    protected string $guard_name = 'tenant';

    public function getFillable(): array
    {
        return [
            ...parent::getFillable(),
            'branch_id',
        ];
    }

    /**
     * @return BelongsTo<TenantBranch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(TenantBranch::class);
    }

    public function save(array $options = []): bool
    {
        if (! $this->exists || ! $this->isDirty('is_active') || $this->getAttribute('is_active')) {
            return parent::save($options);
        }

        return $this->getConnection()->transaction(function () use ($options): bool {
            $this->assertAdministratorCanBeRemoved();

            return parent::save($options);
        });
    }

    public function delete(): ?bool
    {
        return $this->getConnection()->transaction(function (): ?bool {
            if ($this->exists) {
                $this->assertAdministratorCanBeRemoved();
            }

            return parent::delete();
        });
    }

    public function removeRole($role): static
    {
        $name = (string) config('filament-shield.super_admin.name');
        $removesAdministrator = collect([$role])
            ->flatten()
            ->contains(function (mixed $candidate) use ($name): bool {
                if ($candidate instanceof PermissionRole) {
                    return $candidate->name === $name;
                }

                $candidate = $candidate instanceof BackedEnum ? $candidate->value : $candidate;

                return $candidate === $name || is_numeric($candidate) && $this->roles()->whereKey($candidate)->where('name', $name)->exists();
            });

        if (! $removesAdministrator) {
            return parent::removeRole($role);
        }

        return $this->getConnection()->transaction(function () use ($role): static {
            $this->assertAdministratorCanBeRemoved();

            return parent::removeRole($role);
        });
    }

    /** Must be called in the transaction that deactivates, deletes, or demotes the account. */
    public function assertAdministratorCanBeRemoved(array $retainedRoleIds = []): void
    {
        abort_unless(tenancy()->initialized && $this->authorizationTenantId() === (string) tenant()->getTenantKey(), 403);

        $role = Role::query()
            ->where('guard_name', 'tenant')
            ->where('name', config('filament-shield.super_admin.name'))
            ->lockForUpdate()
            ->first(['id']);

        if ($role === null || in_array((int) $role->id, array_map(intval(...), $retainedRoleIds), true)) {
            return;
        }

        $administrators = self::query()
            ->where('is_active', true)
            ->whereHas('roles', fn (Builder $query): Builder => $query->whereKey($role->id));

        if ((clone $administrators)->whereKey($this->getKey())
            ->lockForUpdate()
            ->first(['id']) !== null
            && $administrators->whereKeyNot($this->getKey())->lockForUpdate()->first(['id']) === null) {
            throw ValidationException::withMessages(['roles' => __('iam::messages.last_tenant_administrator')]);
        }
    }

    public function getAvatarAttribute(): ?string
    {
        $mediaUrl = $this->getFirstMediaUrl('avatars');

        return $mediaUrl ? $mediaUrl : null;
    }

    public function getFilamentAvatarUrl(): ?string
    {
        return $this->avatar;
    }
}
