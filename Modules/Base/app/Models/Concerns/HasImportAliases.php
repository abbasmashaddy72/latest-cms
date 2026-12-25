<?php

declare(strict_types=1);

namespace Modules\Base\Models\Concerns;

use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Base\Support\ImportAliases;

trait HasImportAliases
{
    public function initializeHasImportAliases(): void
    {
        $this->mergeCasts(['import_aliases' => 'array']);
    }

    public static function bootHasImportAliases(): void
    {
        static::creating(fn (self $record) => $record->validateImportAliases());
        static::updating(fn (self $record) => $record->validateImportAliases());
    }

    public function importAliasIdentity(): string
    {
        return 'name';
    }

    /** @return list<string> */
    protected function importAliasScope(): array
    {
        return [];
    }

    public function validateImportAliases(): void
    {
        $column = $this->importAliasIdentity();
        $scope = $this->importAliasScope();
        if ($this->exists && ! $this->isDirty(['import_aliases', $column, ...$scope])) {
            return;
        }

        if ($this->exists && ! array_key_exists('import_aliases', $this->attributes)) {
            $val = $this->newQuery()->whereKey($this->getKey())->value('import_aliases');
            $this->setAttribute('import_aliases', $val);
            $this->syncOriginalAttribute('import_aliases');
        }

        $input = $this->getAttribute('import_aliases') ?? [];
        validator(['import_aliases' => $input], [
            'import_aliases' => ['array', 'list', 'max:150'],
            'import_aliases.*' => ['required', 'string', 'max:150'],
        ])->validate();

        $aliases = array_map(Str::squish(...), $input);
        $keys = array_map(ImportAliases::key(...), $aliases);
        $name = ImportAliases::key((string) $this->getAttribute($column));
        if (count(array_unique($keys)) !== count($keys) || in_array($name, $keys, true) || in_array('', $keys, true)) {
            throw ValidationException::withMessages(['import_aliases' => __('base::messages.import_alias_duplicate')]);
        }

        $query = $this->newQuery();
        if (method_exists($this, 'trashed')) {
            $query->withTrashed();
        }
        if ($this->exists) {
            $query->whereKeyNot($this->getKey());
        }
        foreach ($scope as $field) {
            $query->where($field, $this->getAttributes()[$field] ?? null);
        }

        $columnSql = $query->getQuery()->getGrammar()->wrap($this->qualifyColumn($column));
        $query->where(fn ($query) => $query->whereNotNull('import_aliases')->orWhereIn($this->getConnection()->raw("LOWER(TRIM({$columnSql}))"), $keys));
        foreach ($query->lazyById(200) as $record) {
            $otherAliases = array_map(ImportAliases::key(...), $record->import_aliases ?? []);
            if (in_array($name, $otherAliases, true)
                || array_intersect($keys, [ImportAliases::key((string) $record->getAttribute($column)), ...$otherAliases]) !== []) {
                throw ValidationException::withMessages(['import_aliases' => __('base::messages.import_alias_conflict', ['name' => $record->getAttribute($column)])]);
            }
        }

        $this->setAttribute('import_aliases', $aliases === [] ? null : $aliases);
    }
}
