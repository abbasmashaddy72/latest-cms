<?php

declare(strict_types=1);

namespace Modules\Base\Database;

use LogicException;
use Modules\Base\Contracts\DemoCleanupAuthorization;

/**
 * @template TModel of \Illuminate\Database\Eloquent\Model
 *
 * @extends PreservedRecordBuilder<TModel>
 */
class RetainedRecordBuilder extends PreservedRecordBuilder
{
    public function delete(): int
    {
        if (app()->bound(DemoCleanupAuthorization::class) && app(DemoCleanupAuthorization::class)->allows($this->getModel())) {
            $this->whereKey($this->getModel()->getKey());

            return parent::delete();
        }

        throw new LogicException('Historical records cannot be deleted; use the supported state transition.');
    }
}
