<?php

declare(strict_types=1);

namespace Modules\Base\Models\Concerns;

use Illuminate\Database\Query\Builder;
use LogicException;
use Modules\Base\Contracts\DemoCleanupAuthorization;
use Modules\Base\Database\RetainedRecordBuilder;

/** Receipts, evidence and tenant identities are retained, including quiet/bulk operations. */
trait RetainsBusinessRecord
{
    public function delete(): ?bool
    {
        if (app()->bound(DemoCleanupAuthorization::class) && app(DemoCleanupAuthorization::class)->allows($this)) {
            return parent::delete();
        }

        throw new LogicException('Historical records cannot be deleted; use the supported state transition.');
    }

    /**
     * @param Builder $query
     * @return RetainedRecordBuilder<static>
     */
    public function newEloquentBuilder($query): RetainedRecordBuilder
    {
        return new RetainedRecordBuilder($query);
    }
}
