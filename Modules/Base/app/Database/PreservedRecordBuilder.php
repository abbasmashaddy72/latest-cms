<?php

declare(strict_types=1);

namespace Modules\Base\Database;

use Illuminate\Database\Eloquent\Builder;
use LogicException;
use Modules\Base\Contracts\DemoCleanupAuthorization;

/**
 * @template TModel of \Illuminate\Database\Eloquent\Model
 *
 * @extends Builder<TModel>
 */
class PreservedRecordBuilder extends Builder
{
    public function forceDelete(): int
    {
        if (app()->bound(DemoCleanupAuthorization::class) && app(DemoCleanupAuthorization::class)->allows($this->getModel())) {
            $this->whereKey($this->getModel()->getKey());

            return parent::forceDelete();
        }

        throw new LogicException('Business history must be archived, never permanently deleted.');
    }
}
