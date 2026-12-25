<?php

declare(strict_types=1);

namespace Modules\IAM\Authorization;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use LogicException;
use Modules\Base\Contracts\ContextProvider;
use Modules\Base\Models\City;
use Modules\Base\Models\Country;
use Modules\Base\Models\State;
use Modules\IAM\Models\BaseUser;
use Modules\IAM\Models\CentralUser;

class AuthorizedBatch
{
    /** @param iterable<mixed> $records */
    public function run(Authenticatable $actor, string $ability, iterable $records, callable $operation): mixed
    {
        $records = collect($records);
        abort_unless($actor instanceof BaseUser && app(ActorBoundary::class)->allows($actor), 403);

        if ($records->isEmpty() || $records->count() > 1000) {
            throw new LogicException('A bounded non-empty batch is required.');
        }

        if ($records->contains(fn ($record): bool => ! $record instanceof Model || ! $record->exists || $record->getKey() === null)) {
            throw new LogicException('Every batch target must be a persisted model.');
        }

        /** @var Collection<array-key, Model> $records */
        if ($records->map(fn (Model $record): string => $record::class . ':' . $record->getConnection()->getName() . ':' . $record->getKey())
            ->unique()
            ->count() !== $records->count()) {
            throw new LogicException('Duplicate targets are not allowed in an authorized batch.');
        }
        $connection = $records->first()->getConnection();
        $sameConnection = $actor->getConnection()->getName() === $connection->getName();
        abort_unless($sameConnection || $records->every(fn (Model $record): bool => $this->isCentralGeographyTarget($actor, $record)), 403);

        $run = fn (): mixed => $connection->transaction(function () use ($actor, $ability, $records, $operation, $connection): mixed {
            $currentActor = $actor->newQuery()
                ->whereKey($actor->getAuthIdentifier())
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();
            abort_unless($currentActor instanceof BaseUser && app(ActorBoundary::class)->allows($currentActor), 403);
            $currentActor->unsetRelation('permissions')->unsetRelation('roles');

            $fresh = $records->map(function (Model $record) use ($currentActor, $ability, $connection): Model {
                abort_unless(($this->isCentralGeographyTarget($currentActor, $record) || app(ActorBoundary::class)->allows($currentActor, $record)) && $record->getConnection()->getName() === $connection->getName(), 403);
                $query = $record->newQuery();

                if (method_exists($record, 'bootSoftDeletes')) {
                    $query->withoutGlobalScope(SoftDeletingScope::class);
                }
                $current = $query->whereKey($record->getKey())->lockForUpdate()->firstOrFail();
                $currentActor->unsetRelation('permissions')->unsetRelation('roles');
                Gate::forUser($currentActor)->authorize($ability, $current);

                return $current;
            });

            return $operation(new EloquentCollection($fresh->all()));
        });

        // Shared geography lives in its own SQLite database. Hold the Central
        // actor's lock while authorizing and mutating the reference transaction.
        // All targets are authorized before any operation; tenant/model batches
        // still require the same owning connection and retain their boundary.
        return $sameConnection ? $run() : $actor->getConnection()->transaction($run);
    }

    private function isCentralGeographyTarget(BaseUser $actor, Model $record): bool
    {
        return $actor instanceof CentralUser
            && app(ContextProvider::class)->current()->tenantId === null
            && in_array($record::class, [Country::class, State::class, City::class], true)
            && $record->getConnectionName() === config('base.geography_connection');
    }
}
