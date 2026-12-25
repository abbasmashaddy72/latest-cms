<?php

declare(strict_types=1);

namespace Modules\Base\Database;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class BoundedQuery
{
    public function assertWithin(Builder|Relation $query, int $limit = 50000, string $field = 'dateRange'): void
    {
        $builder = clone ($query instanceof Relation ? $query->getQuery() : $query);

        if ($limit < 1) {
            throw new InvalidArgumentException('The report row limit must be positive.');
        }
        $bounded = $builder->setEagerLoads([])
            ->select($builder->getModel()->qualifyColumn($builder->getModel()->getKeyName()))
            ->limit($limit + 1)
            ->toBase();

        if ($bounded->newQuery()->fromSub($bounded, 'bounded_report')->count() > $limit) {
            throw ValidationException::withMessages([$field => __('base::messages.reports.shorten_range', ['limit' => $limit])]);
        }
    }
}
