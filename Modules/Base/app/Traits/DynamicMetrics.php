<?php

declare(strict_types=1);

namespace Modules\Base\Traits;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\Carbon;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use Modules\Base\Contracts\ProjectsMetrics;
use Modules\Base\Database\BoundedQuery;
use Modules\Base\Database\DateBounds;
use Modules\Base\Support\MoneyHelpers;
use Throwable;

trait DynamicMetrics
{
    use HasDateRangeParser;

    private const DATABASE_AGGREGATES = [
        'count',
        'sum',
        'avg',
        'min',
        'max',
    ];

    private const DATABASE_OPERATORS = [
        '=',
        '==',
        '!=',
        '<>',
        '>',
        '>=',
        '<',
        '<=',
    ];

    /**
     * @return Collection<array-key, mixed>
     */
    public function fetchDynamicMetricsData(array|string $models, array $metrics, ?Carbon $startDate = null, ?Carbon $endDate = null, ?Closure $additionalFilters = null, string|Closure|null $groupByColumn = null, string $dateColumn = 'created_at', array $relations = []): Collection
    {
        [$startDate, $endDate] = $this->prepareDateRange($startDate, $endDate);

        if ($this->canAggregateMetricsInDatabase($groupByColumn, $metrics)) {
            return $this->fetchDatabaseAggregatedMetrics($models, $metrics, $startDate, $endDate, $additionalFilters, $groupByColumn, $dateColumn);
        }
        $groupBy = $this->getGroupByClosure($groupByColumn);
        $data = [];

        foreach ((array) $models as $model) {
            $query = $model::query()->whereBetween($dateColumn, DateBounds::forColumn(new $model, $dateColumn, $startDate, $endDate));
            $eagerLoads = array_values(array_unique([
                ...$relations,
                ...$this->resolveAutoRelations($model, $groupByColumn, $metrics),
            ]));

            if ($eagerLoads !== []) {
                $query->with($eagerLoads);
            }
            $query = $this->applyQueryFilter($query, $additionalFilters);
            app(BoundedQuery::class)->assertWithin($query, 50000);
            $records = $query->get();

            if ($records->isEmpty()) {
                continue;
            }
            $groupedData = $this->recursiveGroupBy($records, $groupBy, $metrics);
            $data = $this->deepMerge($data, $groupedData->toArray());
        }

        return collect($data);
    }

    public function getMetricChartData(array|string $models, string $metricType, string $column = 'id', ?Carbon $startDate = null, ?Carbon $endDate = null, ?Closure $condition = null, string $dateColumn = 'created_at'): array
    {
        if (! in_array($metricType, [
            'count',
            'sum',
        ], true)) {
            throw new InvalidArgumentException("Unsupported chart metric type: {$metricType}");
        }
        [$startDate, $endDate] = $this->prepareDateRange($startDate, $endDate);
        $interval = $this->determineDateInterval($startDate, $endDate);
        $dateRanges = $this->generateDateRange($startDate, $endDate, $interval);
        $totals = array_fill(0, count($dateRanges), 0);

        if ($dateRanges === []) {
            return $totals;
        }

        foreach ((array) $models as $model) {
            $query = $model::query()->whereBetween($dateColumn, DateBounds::forColumn(new $model, $dateColumn, $startDate, $endDate));
            $query = $this->applyQueryFilter($query, $condition);
            $modelInstance = $query->getModel();
            $grammar = $query->getQuery()->getGrammar();
            $wrappedDateColumn = $grammar->wrap($modelInstance->qualifyColumn($dateColumn));
            $wrappedValueColumn = $modelInstance instanceof ProjectsMetrics ? $modelInstance->metricExpression($column) : $grammar->wrap($modelInstance->qualifyColumn($column));

            foreach ($dateRanges as $index => $range) {
                $alias = "metric_{$index}";
                $wrappedAlias = $grammar->wrap($alias);
                $expression = $metricType === 'sum' ? "COALESCE(SUM(CASE WHEN {$wrappedDateColumn} BETWEEN ? AND ? THEN {$wrappedValueColumn} ELSE 0 END), 0)" : "SUM(CASE WHEN {$wrappedDateColumn} BETWEEN ? AND ? THEN 1 ELSE 0 END)";
                $query->selectRaw("{$expression} AS {$wrappedAlias}", DateBounds::forColumn($query->getModel(), $dateColumn, $range['startDay'], $range['endDay']));
            }
            $result = $query->first();

            foreach (array_keys($dateRanges) as $index) {
                $value = $result?->getAttribute("metric_{$index}") ?? 0;
                $totals[$index] = $metricType === 'count'
                    ? (int) $totals[$index] + (int) $value
                    : (string) BigDecimal::of((string) $totals[$index])->plus((string) $value);
            }
        }

        return $totals;
    }

    public function getMetricData(array|string $models, string $metricType, string $column, ?Carbon $startDate = null, ?Carbon $endDate = null, ?Closure $condition = null, string $dateColumn = 'created_at'): int|float|string
    {
        if (! in_array($metricType, [
            'count',
            'sum',
        ], true)) {
            throw new InvalidArgumentException("Unsupported metric type: {$metricType}");
        }
        [$startDate, $endDate] = $this->prepareDateRange($startDate, $endDate);
        $total = BigDecimal::zero();

        foreach ((array) $models as $model) {
            $query = $model::query()->whereBetween($dateColumn, DateBounds::forColumn(new $model, $dateColumn, $startDate, $endDate));
            $query = $this->applyQueryFilter($query, $condition);
            $instance = $query->getModel();
            $value = $metricType === 'sum' && $instance instanceof ProjectsMetrics
                ? $query->selectRaw('COALESCE(SUM(' . $instance->metricExpression($column) . '), 0) AS metric_total')->value('metric_total')
                : ($metricType === 'sum' ? $query->sum($column) : $query->count());
            $total = $total->plus((string) $value);
        }

        return MoneyHelpers::numberToIndianFormat((string) $total);
    }

    /** @param list<int|float|string> $values */
    protected function metricChartTotal(array $values): string
    {
        $total = BigDecimal::zero();
        foreach ($values as $value) {
            $total = $total->plus((string) $value);
        }

        return MoneyHelpers::numberToIndianFormat((string) $total);
    }

    protected function getDateRange(): array
    {
        return $this->parseDateRange($this->filters['dateRange'] ?? [
            now()->startOfMonth(),
            now()->endOfMonth(),
        ]);
    }

    protected function applyCondition(Collection $group, array|Closure|null $condition): Collection
    {
        if ($condition instanceof Closure) {
            $result = $condition($group);

            return $result instanceof Collection ? $result : $group;
        }

        if (is_array($condition) && isset($condition['field'])) {
            return $group->where($condition['field'], $condition['operator'] ?? '=', $condition['value'] ?? null);
        }

        return $group;
    }

    protected function calculateAverageDateInterval(Collection $group, string $startColumn, string $endColumn): float
    {
        $dateDiffs = $group->map(fn ($item): ?int => $this->calculateDateDifference(data_get($item, $startColumn), data_get($item, $endColumn)))
            ->filter(fn (?int $days): bool => $days !== null);

        return $dateDiffs->isNotEmpty() ? (float) $dateDiffs->average() : 0.0;
    }

    protected function calculateNextDate(string $date, string $interval): Carbon
    {
        $baseDate = Carbon::parse($date);

        return match ($interval) {
            'daily' => $baseDate->copy()->addDay(),
            'weekly' => $baseDate->copy()->addWeek(),
            'monthly' => $baseDate->copy()->addMonthNoOverflow(),
            'quarterly' => $baseDate->copy()->addMonthsNoOverflow(3),
            default => throw new InvalidArgumentException("Unsupported date interval: {$interval}"),
        };
    }

    protected function calculateDateDifference(mixed $startValue, mixed $endValue): ?int
    {
        if ($startValue === null || $endValue === null) {
            return null;
        }

        return (int) Carbon::parse($startValue)->diffInDays(Carbon::parse($endValue));
    }

    protected function determineDateInterval(Carbon $startDate, Carbon $endDate): string
    {
        $days = $startDate->diffInDays($endDate);

        return match (true) {
            $days <= 7 => 'daily',
            $days <= 90 => 'weekly',
            $days <= 365 => 'monthly',
            default => 'quarterly',
        };
    }

    protected function generateDateRange(Carbon $startDate, Carbon $endDate, string $interval): array
    {
        if ($startDate->gt($endDate)) {
            return [];
        }
        $ranges = [];
        $currentStart = $startDate->copy();

        while ($currentStart->lte($endDate)) {
            $nextStart = $this->calculateNextDate($currentStart->format('Y-m-d H:i:s'), $interval);
            $currentEnd = $nextStart->copy()->subSecond();

            if ($currentEnd->gt($endDate)) {
                $currentEnd = $endDate->copy();
            }
            $ranges[] = [
                'startDay' => $currentStart->copy(),
                'endDay' => $currentEnd->copy(),
            ];

            if ($currentEnd->gte($endDate)) {
                break;
            }
            $currentStart = $currentEnd->copy()->addSecond();
        }

        return $ranges;
    }

    protected function getGroupByClosure(string|Closure|null $groupByColumn): Closure
    {
        if ($groupByColumn instanceof Closure) {
            return $groupByColumn;
        }

        if ($groupByColumn === null || $groupByColumn === '') {
            return static fn (): string => 'All';
        }

        return static fn ($item): mixed => data_get($item, $groupByColumn);
    }

    protected function processMetricGroup(Collection $group, array $metrics): array
    {
        $result = [];

        foreach ($metrics as $metricKey => $metric) {
            if (! is_array($metric)) {
                throw new InvalidArgumentException("Metric [{$metricKey}] must be an array.");
            }
            [$column, $aggregateFunction, $condition, $secondaryColumn] = array_pad($metric, 4, null);

            if (! is_string($column) || $column === '') {
                throw new InvalidArgumentException("Metric [{$metricKey}] must define a valid column.");
            }
            $filteredGroup = $this->applyCondition($group, $condition);

            if ($aggregateFunction === 'list') {
                $result[$metricKey] = $filteredGroup->pluck($column)->toArray();

                continue;
            }

            if ($aggregateFunction === 'avg_date_interval') {
                $result[$metricKey] = $this->calculateAverageDateInterval($filteredGroup, $column, is_string($secondaryColumn) ? $secondaryColumn : 'settlement_date');

                continue;
            }

            if (! in_array($aggregateFunction, self::DATABASE_AGGREGATES, true)) {
                throw new InvalidArgumentException("Unsupported aggregate function: {$aggregateFunction}");
            }

            if ($aggregateFunction === 'count') {
                $result[$metricKey] = $filteredGroup->pluck($column)
                    ->filter(fn ($value): bool => $value !== null)
                    ->count();

                continue;
            }
            $values = $filteredGroup->map(fn ($item): mixed => $item instanceof ProjectsMetrics ? $item->metricValue($column) : data_get($item, $column))
                ->filter(fn ($value): bool => is_numeric($value));
            $decimals = $values->map(fn ($value): BigDecimal => BigDecimal::of((string) $value));
            $sum = $decimals->reduce(fn (BigDecimal $total, BigDecimal $value): BigDecimal => $total->plus($value), BigDecimal::zero());
            $result[$metricKey] = $decimals->isEmpty() ? 0 : (string) match ($aggregateFunction) {
                'sum' => $sum,
                'avg' => $sum->dividedBy($decimals->count(), 12, RoundingMode::HalfUp),
                'min' => BigDecimal::min(...$decimals->all()),
                'max' => BigDecimal::max(...$decimals->all()),
            };
        }

        return $result;
    }

    protected function prepareDateRange(?Carbon $startDate, ?Carbon $endDate): array
    {
        $start = ($startDate ?? now()->startOfMonth())->copy()->startOfDay();
        $end = ($endDate ?? now()->endOfMonth())->copy()->endOfDay();

        if ($start->gt($end)) {
            [$start, $end] = [
                $end->copy()->startOfDay(),
                $start->copy()->endOfDay(),
            ];
        }

        return [
            $start,
            $end,
        ];
    }

    private function fetchDatabaseAggregatedMetrics(array|string $models, array $metrics, Carbon $startDate, Carbon $endDate, ?Closure $additionalFilters, string $groupByColumn, string $dateColumn): Collection
    {
        $data = [];

        foreach ((array) $models as $model) {
            $query = $model::query()->whereBetween($dateColumn, DateBounds::forColumn(new $model, $dateColumn, $startDate, $endDate));
            $query = $this->applyQueryFilter($query, $additionalFilters);
            $modelInstance = $query->getModel();
            $grammar = $query->getQuery()->getGrammar();
            $groupColumn = $modelInstance->qualifyColumn($groupByColumn);
            $wrappedGroupColumn = $grammar->wrap($groupColumn);
            $wrappedGroupAlias = $grammar->wrap('__group_key');
            $query->selectRaw("{$wrappedGroupColumn} AS {$wrappedGroupAlias}");
            $metricAliases = [];

            foreach ($metrics as $metricKey => $metric) {
                [$column, $aggregateFunction, $condition] = array_pad($metric, 4, null);
                $alias = "__metric_{$metricKey}";
                $metricAliases[$metricKey] = $alias;
                $qualifiedColumn = $modelInstance->qualifyColumn($column);
                $wrappedColumn = $modelInstance instanceof ProjectsMetrics ? $modelInstance->metricExpression($column) : $grammar->wrap($qualifiedColumn);
                $wrappedAlias = $grammar->wrap($alias);
                [$conditionSql, $bindings] = $this->buildDatabaseMetricCondition($query, $condition);
                $expression = $this->buildDatabaseAggregateExpression($aggregateFunction, $wrappedColumn, $conditionSql);
                $query->selectRaw("{$expression} AS {$wrappedAlias}", $bindings);
            }
            $rows = $query->groupBy($groupColumn)->get();

            foreach ($rows as $row) {
                $groupKey = $row->getAttribute('__group_key');
                $groupKey = $groupKey === null || $groupKey === '' ? 'Unknown' : (string) $groupKey;
                $groupMetrics = [];

                foreach ($metricAliases as $metricKey => $alias) {
                    $groupMetrics[$metricKey] = $this->normalizeDatabaseMetricValue($metrics[$metricKey][1] ?? null, $row->getAttribute($alias));
                }
                $data[$groupKey] = isset($data[$groupKey]) ? $this->deepMerge($data[$groupKey], $groupMetrics) : $groupMetrics;
            }
        }

        return collect($data);
    }

    private function buildDatabaseAggregateExpression(string $aggregateFunction, string $wrappedColumn, ?string $conditionSql): string
    {
        if ($conditionSql === null) {
            return match ($aggregateFunction) {
                'count' => "COUNT({$wrappedColumn})",
                'sum' => "COALESCE(SUM({$wrappedColumn}), 0)",
                'avg' => "COALESCE(AVG({$wrappedColumn}), 0)",
                'min' => "COALESCE(MIN({$wrappedColumn}), 0)",
                'max' => "COALESCE(MAX({$wrappedColumn}), 0)",
                default => throw new InvalidArgumentException("Unsupported database aggregate: {$aggregateFunction}"),
            };
        }

        return match ($aggregateFunction) {
            'count' => "COUNT(CASE WHEN {$conditionSql} THEN {$wrappedColumn} END)",
            'sum' => "COALESCE(SUM(CASE WHEN {$conditionSql} THEN {$wrappedColumn} ELSE 0 END), 0)",
            'avg' => "COALESCE(AVG(CASE WHEN {$conditionSql} THEN {$wrappedColumn} END), 0)",
            'min' => "COALESCE(MIN(CASE WHEN {$conditionSql} THEN {$wrappedColumn} END), 0)",
            'max' => "COALESCE(MAX(CASE WHEN {$conditionSql} THEN {$wrappedColumn} END), 0)",
            default => throw new InvalidArgumentException("Unsupported database aggregate: {$aggregateFunction}"),
        };
    }

    private function normalizeDatabaseMetricValue(?string $aggregateFunction, mixed $value): int|float|string
    {
        if ($value === null) {
            return 0;
        }

        if ($aggregateFunction === 'count') {
            return (int) $value;
        }

        if (in_array($aggregateFunction, [
            'sum',
            'avg',
            'min',
            'max',
        ], true)) {
            return is_numeric($value) ? (string) BigDecimal::of((string) $value) : $value;
        }

        return $value;
    }

    private function canAggregateMetricsInDatabase(string|Closure|null $groupByColumn, array $metrics): bool
    {
        if (! is_string($groupByColumn) || $groupByColumn === '' || str_contains($groupByColumn, '.') || $metrics === []) {
            return false;
        }

        foreach ($metrics as $metric) {
            if (! is_array($metric)) {
                return false;
            }
            [$column, $aggregateFunction, $condition, $secondaryColumn] = array_pad($metric, 4, null);

            if (! is_string($column) || $column === '' || str_contains($column, '.') || ! in_array($aggregateFunction, self::DATABASE_AGGREGATES, true) || $secondaryColumn !== null) {
                return false;
            }

            if ($condition instanceof Closure || $condition !== null && ! $this->isDatabaseMetricConditionSupported($condition)) {
                return false;
            }
        }

        return true;
    }

    private function isDatabaseMetricConditionSupported(mixed $condition): bool
    {
        if (! is_array($condition)) {
            return false;
        }

        if (! isset($condition['field']) || ! is_string($condition['field']) || $condition['field'] === '' || str_contains($condition['field'], '.')) {
            return false;
        }
        $operator = strtolower((string) ($condition['operator'] ?? '='));

        return in_array($operator, self::DATABASE_OPERATORS, true);
    }

    private function buildDatabaseMetricCondition(Builder $query, ?array $condition): array
    {
        if ($condition === null) {
            return [
                null,
                [],
            ];
        }
        $field = (string) $condition['field'];
        $operator = strtolower((string) ($condition['operator'] ?? '='));
        $value = $condition['value'] ?? null;

        if ($operator === '==') {
            $operator = '=';
        }
        $model = $query->getModel();
        $grammar = $query->getQuery()->getGrammar();
        $wrappedField = $grammar->wrap($model->qualifyColumn($field));

        if ($value === null) {
            return match ($operator) {
                '!=', '<>' => [
                    "{$wrappedField} IS NOT NULL",
                    [],
                ],
                default => [
                    "{$wrappedField} IS NULL",
                    [],
                ],
            };
        }

        return [
            "{$wrappedField} {$operator} ?",
            [$value],
        ];
    }

    private function applyQueryFilter(Builder $query, ?Closure $filter): Builder
    {
        if (method_exists($this, 'scopeMetricQuery')) {
            $query = $this->scopeMetricQuery($query);
        }

        if ($filter === null) {
            return $query;
        }
        $filteredQuery = $filter($query);

        return $filteredQuery instanceof Builder ? $filteredQuery : $query;
    }

    private function recursiveGroupBy(Collection $collection, Closure $groupByClosure, array $metrics): Collection
    {
        return $collection->groupBy(function ($item) use ($groupByClosure): string|int {
            $keys = $groupByClosure($item);
            $key = is_array($keys) ? $keys[0] ?? 'Unknown' : $keys;

            return $key === null || $key === '' ? 'Unknown' : $key;
        })
            ->map(function (Collection $group) use ($groupByClosure, $metrics) {
                $keys = $groupByClosure($group->first());

                if (is_array($keys) && count($keys) > 1) {
                    $remaining = static fn ($item): array => array_slice((array) $groupByClosure($item), 1);

                    return $this->recursiveGroupBy($group, $remaining, $metrics);
                }

                return $this->processMetricGroup($group, $metrics);
            });
    }

    private function resolveAutoRelations(string $modelClass, string|Closure|null $groupByColumn, array $metrics): array
    {
        $fields = collect();

        if (is_string($groupByColumn)) {
            $fields->push($groupByColumn);
        }

        foreach ($metrics as $metric) {
            if (! is_array($metric)) {
                continue;
            }
            [$column, , $condition, $secondaryColumn] = array_pad($metric, 4, null);

            if (is_string($column)) {
                $fields->push($column);
            }

            if (is_string($secondaryColumn)) {
                $fields->push($secondaryColumn);
            }

            if (is_array($condition) && isset($condition['field']) && is_string($condition['field'])) {
                $fields->push($condition['field']);
            }
        }

        return $fields->filter(fn ($field): bool => is_string($field) && str_contains($field, '.'))
            ->map(fn (string $field): ?string => $this->resolveRelationPath($modelClass, $field))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    private function resolveRelationPath(string $modelClass, string $field): ?string
    {
        $segments = explode('.', $field);

        if (count($segments) < 2) {
            return null;
        }
        array_pop($segments);
        $model = new $modelClass;
        $relations = [];

        foreach ($segments as $segment) {
            if (! method_exists($model, $segment)) {
                break;
            }

            try {
                $relation = $model->{$segment}();
            } catch (Throwable) {
                break;
            }

            if (! $relation instanceof Relation) {
                break;
            }
            $relations[] = $segment;
            $model = $relation->getRelated();
        }

        return $relations !== [] ? implode('.', $relations) : null;
    }

    private function deepMerge(array $base, array $merge): array
    {
        foreach ($merge as $key => $value) {
            if (! array_key_exists($key, $base)) {
                $base[$key] = $value;

                continue;
            }

            if (is_array($base[$key]) && is_array($value)) {
                $base[$key] = array_is_list($base[$key]) && array_is_list($value) ? array_merge($base[$key], $value) : $this->deepMerge($base[$key], $value);

                continue;
            }

            if (is_numeric($base[$key]) && is_numeric($value)) {
                $base[$key] = is_int($base[$key]) && is_int($value)
                    ? $base[$key] + $value
                    : (string) BigDecimal::of((string) $base[$key])->plus((string) $value);
            }
        }

        return $base;
    }
}
