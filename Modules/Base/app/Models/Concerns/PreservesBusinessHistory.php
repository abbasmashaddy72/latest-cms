<?php

declare(strict_types=1);

namespace Modules\Base\Models\Concerns;

use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Query\Builder;
use LogicException;
use Modules\Base\Contracts\DemoCleanupAuthorization;
use Modules\Base\Database\PreservedRecordBuilder;

/** Archive only this record; independently owned children retain their lifecycle. */
trait PreservesBusinessHistory
{
    use SoftDeletes {
        forceDelete as private forceDeleteVerifiedDemo;
    }

    public function forceDelete(): ?bool
    {
        if (app()->bound(DemoCleanupAuthorization::class) && app(DemoCleanupAuthorization::class)->allows($this)) {
            return $this->forceDeleteVerifiedDemo();
        }

        throw new LogicException('Business history must be archived, never permanently deleted.');
    }

    /**
     * @param Builder $query
     * @return PreservedRecordBuilder<static>
     */
    public function newEloquentBuilder($query): PreservedRecordBuilder
    {
        return new PreservedRecordBuilder($query);
    }
}
