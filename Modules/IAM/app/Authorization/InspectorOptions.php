<?php

declare(strict_types=1);

namespace Modules\IAM\Authorization;

use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Modules\IAM\Contracts\AuthorizationInspector;
use Modules\IAM\Models\BaseUser;
use Stringable;

/** Read-only, panel-scoped record lookup for the authorization inspector. */
class InspectorOptions
{
    /** @return array<class-string<Model>, string> */
    public function resources(): array
    {
        $registered = app(AuthorizationInspector::class)->resources();
        $result = [];

        foreach ($this->resourceClasses() as $model => $resource) {
            if (isset($registered[$model])) {
                $result[$model] = $resource::getModelLabel();
            }
        }

        asort($result);

        return $result;
    }

    /** @return array<string, string> */
    public function records(string $modelClass, string $search = ''): array
    {
        $resource = $this->authorizedResource($modelClass);
        $operator = $this->operator();
        $model = new $modelClass;
        $query = $model->newQuery();
        $search = trim($search);

        if ($search !== '') {
            $columns = $this->searchColumns($model, $resource);
            $query->where(function ($query) use ($columns, $search, $model): void {
                foreach ($columns as $column) {
                    $query->orWhere($column, 'like', '%' . addcslashes($search, '%_\\') . '%');
                }

                if ($model->getKeyType() === 'string' || ctype_digit($search)) {
                    $query->orWhere($model->getQualifiedKeyName(), '=', $search);
                }
            });
        }

        $options = [];

        foreach ($query->limit(100)->get() as $record) {
            if ($this->mayView($operator, $record)) {
                $options[(string) $record->getKey()] = $this->recordLabel($record, $resource);

                if (count($options) >= 50) {
                    break;
                }
            }
        }

        return $options;
    }

    public function recordLabelFor(string $modelClass, string|int $key): ?string
    {
        $resource = $this->authorizedResource($modelClass);
        $record = (new $modelClass)->newQuery()->find($key);

        return $record && $this->mayView($this->operator(), $record)
            ? $this->recordLabel($record, $resource)
            : null;
    }

    /** @return array<string, string> */
    public function actors(string $search = ''): array
    {
        $operator = $this->operator();
        $query = $operator->newQuery()->where('is_active', true);
        $search = trim($search);

        if ($search !== '') {
            $query->where(function ($query) use ($search): void {
                $query->where('name', 'like', '%' . addcslashes($search, '%_\\') . '%')->orWhere('email', 'like', '%' . addcslashes($search, '%_\\') . '%');
            });
        }

        $options = [];

        foreach ($query->limit(100)->get() as $actor) {
            if ($this->mayViewActor($operator, $actor)) {
                $options[(string) $actor->getKey()] = $this->actorLabel($actor);
            }
        }

        return $options;
    }

    public function actorLabelFor(string|int $key): ?string
    {
        $operator = $this->operator();
        $actor = $operator->newQuery()
            ->whereKey($key)
            ->where('is_active', true)
            ->first();

        return $actor && $this->mayViewActor($operator, $actor) ? $this->actorLabel($actor) : null;
    }

    public function authorizeSelection(string $modelClass, string|int $recordKey, string|int $actorKey): void
    {
        abort_unless($this->recordLabelFor($modelClass, $recordKey) !== null, 403);
        abort_unless($this->actorLabelFor($actorKey) !== null, 403);
    }

    private function authorizedResource(string $modelClass): string
    {
        abort_unless(isset($this->resources()[$modelClass]), 403);

        return $this->resourceClasses()[$modelClass];
    }

    /** @return array<class-string<Model>, class-string> */
    private function resourceClasses(): array
    {
        $resources = [];

        foreach (Filament::getCurrentOrDefaultPanel()?->getResources() ?? [] as $resource) {
            $model = $resource::getModel();

            if (is_subclass_of($model, Model::class)) {
                $resources[$model] = $resource;
            }
        }

        return $resources;
    }

    /** @return list<string> */
    private function searchColumns(Model $model, string $resource): array
    {
        $candidates = $this->titleAttributes($resource);
        $columns = $model->getConnection()->getSchemaBuilder()->getColumnListing($model->getTable());

        return array_values(array_intersect($candidates, $columns));
    }

    /** @return list<string> */
    private function titleAttributes(string $resource): array
    {
        return array_values(array_unique(array_filter([
            $resource::getRecordTitleAttribute(),
            'name',
            'account_name',
            'title',
            'display_name',
            'full_name',
            'subject',
            'label',
            'code',
            'reference',
            'number',
            'policy_number',
            'invoice_number',
            'ticket_number',
        ], fn (mixed $attribute): bool => is_string($attribute) && $attribute !== '')));
    }

    private function recordLabel(Model $record, string $resource): string
    {
        // Only read attributes actually hydrated by Eloquent. Strict mode throws
        // MissingAttributeException when a guessed label column is absent.
        $attributes = $record->getAttributes();
        $title = null;

        foreach ($this->titleAttributes($resource) as $attribute) {
            if (! array_key_exists($attribute, $attributes)) {
                continue;
            }

            $value = $record->getAttribute($attribute);

            if (! is_scalar($value) && ! $value instanceof Stringable) {
                continue;
            }

            $value = trim((string) $value);

            if ($value !== '') {
                $title = $value;

                break;
            }
        }

        $title ??= class_basename($record);

        return $title . ' (#' . $record->getKey() . ')';
    }

    private function actorLabel(BaseUser $actor): string
    {
        return $actor->name . ' (' . $actor->email . ', #' . $actor->getKey() . ')';
    }

    private function mayView(BaseUser $operator, Model $record): bool
    {
        return app(ActorBoundary::class)->allows($operator, $record)
            && Gate::forUser($operator)->allows('view', $record);
    }

    private function mayViewActor(BaseUser $operator, BaseUser $actor): bool
    {
        return app(ActorBoundary::class)->allows($actor)
            && app(ActorBoundary::class)->allows($operator, $actor)
            && ((string) $operator->getKey() === (string) $actor->getKey()
                || Gate::forUser($operator)->allows('view', $actor));
    }

    private function operator(): BaseUser
    {
        abort_unless(app(AuthorizationInspector::class)->canInspect(), 403);
        $user = auth(tenancy()->initialized ? 'tenant' : 'web')->user();
        abort_unless($user instanceof BaseUser, 403);

        return $user;
    }
}
