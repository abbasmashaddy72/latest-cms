<?php

declare(strict_types=1);

namespace Modules\CMS\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Modules\CMS\Filament\Resources\BlockTypeResource;
use Modules\IAM\Authorization\AbstractShieldResourcePolicy;
use Modules\IAM\Authorization\Concerns\ShieldCrudAbilities;

class BlockTypePolicy extends AbstractShieldResourcePolicy
{
    use ShieldCrudAbilities;

    protected const RESOURCE = BlockTypeResource::class;

    public function create(Authenticatable $user): bool
    {
        return false;
    }

    public function delete(Authenticatable $user, Model $record): bool
    {
        return false;
    }

    public function deleteAny(Authenticatable $user): bool
    {
        return false;
    }

    public function forceDelete(Authenticatable $user, Model $record): bool
    {
        return false;
    }

    public function forceDeleteAny(Authenticatable $user): bool
    {
        return false;
    }

    public function reorder(Authenticatable $user): bool
    {
        return false;
    }

    public function replicate(Authenticatable $user, Model $record): bool
    {
        return false;
    }

    public function restore(Authenticatable $user, Model $record): bool
    {
        return false;
    }

    public function restoreAny(Authenticatable $user): bool
    {
        return false;
    }
}
