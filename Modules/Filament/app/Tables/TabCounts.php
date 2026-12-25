<?php

declare(strict_types=1);

namespace Modules\Filament\Tables;

use Closure;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Str;

final class TabCounts
{
    /**
     * @param Closure(): Builder $source
     * @return Closure(string): int
     */
    public static function grouped(Closure $source, string $column): Closure
    {
        $counts = null;

        return static function (string $value) use ($source, $column, &$counts): int {
            $counts ??= $source()
                ->toBase()
                ->reorder()
                ->select($column)
                ->selectRaw('COUNT(*) AS tab_total')
                ->groupBy($column)
                ->pluck('tab_total', $column)
                ->all();

            return (int) ($counts[$value] ?? 0);
        };
    }

    /**
     * @param array<int|string, Tab> $tabs
     * @param Closure(): Builder $source
     */
    public static function attach(array $tabs, Closure $source): void
    {
        $counts = null;

        foreach ($tabs as $key => $tab) {
            $tab->badge(static function () use ($tabs, $source, $key, &$counts): int {
                $counts ??= self::countMatching($tabs, $source());

                return $counts[$key];
            });
        }
    }

    public static function withoutTrashed(Builder $query): Builder
    {
        $model = $query->getModel();

        if (in_array(SoftDeletes::class, class_uses_recursive($model), true) && method_exists($model, 'getQualifiedDeletedAtColumn')) {
            $query->withoutGlobalScope(SoftDeletingScope::class)->whereNull($model->getQualifiedDeletedAtColumn());
        }

        return $query;
    }

    /**
     * Tab predicates use where clauses on the supplied model query.
     *
     * @param array<int|string, Tab> $tabs
     * @return array<int|string, int>
     */
    private static function countMatching(array $tabs, Builder $source): array
    {
        $query = $source->toBase()->reorder()->select([]);
        $aliases = [];

        foreach ($tabs as $key => $tab) {
            $predicate = $tab->modifyQuery($source->getModel()->newModelQuery())->getQuery();
            $where = Str::after($predicate->getGrammar()->compileWheres($predicate), 'where ');
            $alias = 'tab_count_' . count($aliases);
            $aliases[$key] = $alias;
            $expression = $where === '' ? 'COUNT(*)' : "COUNT(CASE WHEN {$where} THEN 1 END)";
            $query->selectRaw("{$expression} AS {$alias}", $predicate->getRawBindings()['where']);
        }

        $row = $query->first();

        return array_map(static fn (string $alias): int => (int) ($row->{$alias} ?? 0), $aliases);
    }
}
