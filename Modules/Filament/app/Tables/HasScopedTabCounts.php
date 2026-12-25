<?php

declare(strict_types=1);

namespace Modules\Filament\Tables;

use Illuminate\Database\Eloquent\Builder;

/** Count the authorized, filtered records before applying the active tab. */
trait HasScopedTabCounts
{
    protected function tabCountQuery(): Builder
    {
        $query = $this->applyFiltersToTableQuery(static::getResource()::getEloquentQuery());

        return $this->applySearchToTableQuery($query)->reorder();
    }
}
