<?php

declare(strict_types=1);

namespace Modules\Filament\Forms;

use Closure;
use Filament\Forms\Components\Select;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Historical relationships may include archives; new selections may not. */
class HistoricalSelect extends Select
{
    public function relationship(string|Closure|null $name = null, string|Closure|null $titleAttribute = null, ?Closure $modifyQueryUsing = null, bool $ignoreRecord = false): static
    {
        return parent::relationship(
            $name,
            $titleAttribute,
            function (Builder $query, ?string $search = null) use ($modifyQueryUsing): Builder {
                if ($modifyQueryUsing !== null) {
                    $query = $this->evaluate($modifyQueryUsing, ['query' => $query, 'search' => $search]) ?? $query;
                }

                $related = $query->getModel();

                if (! in_array(SoftDeletes::class, class_uses_recursive($related), true)) {
                    return $query;
                }

                if (in_array($this->getRootContainer()->getStatePath(), ['tableFilters', 'tableDeferredFilters', 'filters'], true)) {
                    return $query->withTrashed();
                }

                $relation = $this->getRelationship();
                $original = $relation instanceof BelongsTo ? $this->getRecord()?->getRawOriginal($relation->getForeignKeyName()) : null;

                $ownerKey = $relation instanceof BelongsTo ? $related->qualifyColumn($relation->getOwnerKeyName()) : $related->getQualifiedKeyName();

                return $query->withTrashed()->where(function (Builder $available) use ($related, $original, $ownerKey): void {
                    $available->whereNull($related->getQualifiedDeletedAtColumn());

                    if ($original !== null) {
                        $available->orWhere($ownerKey, $original);
                    }
                });
            },
            $ignoreRecord
        );
    }
}
