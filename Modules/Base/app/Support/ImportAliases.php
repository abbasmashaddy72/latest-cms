<?php

declare(strict_types=1);

namespace Modules\Base\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

final class ImportAliases
{
    public static function key(string $value): string
    {
        return Str::lower(Str::squish($value));
    }

    /** @return list<string> */
    public static function labels(Model $record, string $column = 'name'): array
    {
        $aliases = method_exists($record, 'importAliasIdentity') ? ($record->getAttribute('import_aliases') ?? []) : [];

        return [(string) $record->getAttribute($column), ...$aliases];
    }

    /**
     * @template T of Model
     *
     * @param Builder<T> $query
     * @return list<T>
     */
    public static function matches(Builder $query, string $value, string $column = 'name'): array
    {
        $key = self::key($value);
        if ($key === '') {
            return [];
        }
        $model = $query->getModel();
        $columnSql = $query->getQuery()->getGrammar()->wrap($model->qualifyColumn($column));
        $query = clone $query;
        $query->where(function (Builder $scope) use ($key, $columnSql, $model): void {
            $scope->whereRaw("LOWER(TRIM({$columnSql})) = ?", [$key]);
            if (method_exists($model, 'importAliasIdentity')) {
                $scope->orWhereNotNull($model->qualifyColumn('import_aliases'));
            }
        });

        return self::matchingRecords($query->lazyById(200), $value, $column);
    }

    /**
     * @template T of Model
     *
     * @param iterable<T> $records
     * @return list<T>
     */
    public static function matchingRecords(iterable $records, string $value, string $column = 'name'): array
    {
        $key = self::key($value);
        $matches = [];
        foreach ($records as $record) {
            if ($key !== '' && in_array($key, array_map(self::key(...), self::labels($record, $column)), true)) {
                $matches[] = $record;
                if (count($matches) === 2) {
                    break;
                }
            }
        }

        return $matches;
    }

    /**
     * @template T of Model
     *
     * @param Builder<T> $query
     * @return T|null
     */
    public static function resolve(Builder $query, string $value, string $column = 'name'): ?Model
    {
        $matches = self::matches($query, $value, $column);

        return count($matches) === 1 ? $matches[0] : null;
    }

    /**
     * Build a fast scope-aware lookup of already claimed alias/name keys to avoid collisions while seeding.
     *
     * @param iterable<Model> $records
     * @param callable(Model): string|null $scopeResolver
     * @return array<string, mixed>
     */
    public static function indexClaimedKeys(iterable $records, string $column = 'name', ?callable $scopeResolver = null): array
    {
        $claimed = [];

        foreach ($records as $record) {
            $scope = $scopeResolver !== null ? $scopeResolver($record) : '';
            $owner = $record->getKey();

            foreach (self::labels($record, $column) as $label) {
                $normalized = self::key((string) $label);

                if ($normalized !== '') {
                    $claimed[$scope . '|' . $normalized] = $owner;
                }
            }
        }

        return $claimed;
    }

    /**
     * Append conflict-free import aliases onto a model without removing administrator-defined aliases.
     *
     * @param list<string> $candidates
     * @param array<string, mixed> $claimedKeys
     */
    public static function mergeMissing(Model $record, array $candidates, array &$claimedKeys, string $scope = ''): bool
    {
        $identity = method_exists($record, 'importAliasIdentity') ? $record->importAliasIdentity() : 'name';
        $canonicalKey = self::key((string) $record->getAttribute($identity));
        $existing = array_values(array_map(Str::squish(...), $record->getAttribute('import_aliases') ?? []));
        $merged = $existing;
        $ownKeys = array_flip(array_map(self::key(...), $merged));
        $owner = $record->getKey();
        if ($canonicalKey !== '') {
            $claimedKeys[$scope . '|' . $canonicalKey] ??= $owner;
        }

        foreach ($candidates as $candidate) {
            $squished = Str::squish((string) $candidate);
            $normalized = self::key($squished);

            if ($normalized === '' || $normalized === $canonicalKey || isset($ownKeys[$normalized])) {
                continue;
            }

            $scopedKey = $scope . '|' . $normalized;
            if (array_key_exists($scopedKey, $claimedKeys) && $claimedKeys[$scopedKey] !== $owner) {
                continue;
            }

            if (count($merged) >= 40) {
                break;
            }

            $merged[] = $squished;
            $ownKeys[$normalized] = true;
            $claimedKeys[$scopedKey] = $owner;
        }

        if ($merged === $existing) {
            return false;
        }

        $record->setAttribute('import_aliases', $merged === [] ? null : $merged);
        $record->save();

        return true;
    }
}
