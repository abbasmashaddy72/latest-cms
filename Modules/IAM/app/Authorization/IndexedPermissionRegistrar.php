<?php

declare(strict_types=1);

namespace Modules\IAM\Authorization;

use Illuminate\Database\Eloquent\Collection;
use Modules\IAM\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

class IndexedPermissionRegistrar extends PermissionRegistrar
{
    private ?Collection $indexedCollection = null;

    /** @var array<string, array<string, Permission>>|null */
    private ?array $byGuard = null;

    /** @var array<int, array{Permission, array<string, mixed>}> */
    private array $exposed = [];

    public function getPermissions(array $params = [], bool $onlyOne = false): Collection
    {
        if (! $onlyOne || count($params) !== 2 || ! is_string($params['name'] ?? null)
            || ! is_string($params['guard_name'] ?? null) || is_numeric($params['name']) || is_numeric($params['guard_name'])
            || $this->getPermissionClass() !== Permission::class) {
            return $this->fallback($params, $onlyOne);
        }

        if ($this->permissions === null) {
            parent::getPermissions();
        }
        if ($this->indexedCollection !== $this->permissions) {
            $this->indexCollection();
        }

        if ($this->byGuard === null) {
            return parent::getPermissions($params, $onlyOne);
        }

        // Spatie returns mutable models. Keep its native lookup semantics if a
        // caller edits a returned instance, including before a save.
        foreach ($this->exposed as [$permission, $attributes]) {
            if ($permission->getAttributes() !== $attributes || $permission->getCasts() !== ['id' => 'int']) {
                return $this->fallback($params, $onlyOne);
            }
        }

        $permission = $this->byGuard[$params['guard_name']][$params['name']] ?? null;
        if ($permission === null) {
            return new Collection;
        }

        $this->exposed[spl_object_id($permission)] ??= [$permission, $permission->getAttributes()];

        return new Collection([$permission]);
    }

    public function clearPermissionsCollection(): void
    {
        parent::clearPermissionsCollection();
        $this->resetIndex();
    }

    public function forgetCachedPermissions(): bool
    {
        $this->resetIndex();

        return parent::forgetCachedPermissions();
    }

    private function indexCollection(): void
    {
        $this->resetIndex();
        if (! $this->permissions instanceof Collection) {
            return;
        }

        $this->indexedCollection = $this->permissions;
        $index = [];
        foreach ($this->permissions as $permission) {
            if ($permission::class !== Permission::class || $permission->getCasts() !== ['id' => 'int']
                || $permission->hasGetMutator('name') || $permission->hasAttributeMutator('name')
                || $permission->hasGetMutator('guard_name') || $permission->hasAttributeMutator('guard_name')) {
                return;
            }

            $attributes = $permission->getAttributes();
            $name = $attributes['name'] ?? null;
            $guard = $attributes['guard_name'] ?? null;
            if (! is_string($name) || ! is_string($guard) || is_numeric($name) || is_numeric($guard)) {
                return;
            }

            $index[$guard][$name] ??= $permission;
        }

        $this->byGuard = $index;
    }

    private function fallback(array $params, bool $onlyOne): Collection
    {
        $results = parent::getPermissions($params, $onlyOne);
        $this->resetIndex();
        // A native lookup can expose any part of the collection to its caller.
        $this->indexedCollection = $this->permissions instanceof Collection ? $this->permissions : null;

        return $results;
    }

    private function resetIndex(): void
    {
        $this->indexedCollection = null;
        $this->byGuard = null;
        $this->exposed = [];
    }
}
