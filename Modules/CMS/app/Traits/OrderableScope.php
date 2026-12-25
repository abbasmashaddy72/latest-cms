<?php

declare(strict_types=1);

namespace Modules\CMS\Traits;

trait OrderableScope
{
    public function scopeOrdered($query)
    {
        return $query->orderBy('order');
    }
}
