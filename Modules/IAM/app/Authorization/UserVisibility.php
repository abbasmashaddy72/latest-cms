<?php

declare(strict_types=1);

namespace Modules\IAM\Authorization;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Modules\IAM\Contracts\HierarchyProvider;
use Modules\IAM\Models\AuthorizationScope;
use Modules\IAM\Models\BaseUser;

class UserVisibility
{
    public function apply(Builder $query, ?Authenticatable $actor): void
    {
        if (! $actor instanceof BaseUser || ! app(ActorBoundary::class)->allows($actor, $query->getModel())) {
            $query->whereRaw('1 = 0');

            return;
        }

        if ($actor->can('view_all_user')) {
            return;
        }

        if (! tenancy()->initialized) {
            $query->whereKey($actor->getAuthIdentifier());

            return;
        }
        $grant = AuthorizationScope::where('user_id', $actor->getAuthIdentifier())->where('resource_key', 'user')->first();

        if (! $grant || $grant->scope === RecordScope::Self) {
            $query->whereKey($actor->getAuthIdentifier());

            return;
        }
        $snapshot = app()->bound(HierarchyProvider::class) ? app(HierarchyProvider::class)->snapshot() : null;
        $selection = app(HierarchyScope::class)->select($snapshot, $grant->scope, (int) $actor->getAuthIdentifier(), $grant->department_ids ?? [], $grant->branch_id);
        $query->whereKey($selection->users);
    }

    public function allows(Authenticatable $actor, BaseUser $record): bool
    {
        if (! app(ActorBoundary::class)->allows($actor, $record)) {
            return false;
        }
        $query = $record->newQuery()->withTrashed();
        $this->apply($query, $actor);

        return $query->whereKey($record->getKey())->exists();
    }
}
