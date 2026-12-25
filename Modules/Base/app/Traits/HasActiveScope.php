<?php

declare(strict_types=1);

namespace Modules\Base\Traits;

use Illuminate\Database\Eloquent\Builder;

trait HasActiveScope
{
    /**
     * Scope a query to only include active models.
     *
     * @return Builder
     */
    public function scopeIsActive(Builder $query)
    {
        return $query->where('is_active', true);
    }
}
