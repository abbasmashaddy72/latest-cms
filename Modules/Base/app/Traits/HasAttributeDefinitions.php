<?php

declare(strict_types=1);

namespace Modules\Base\Traits;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Modules\Base\Models\DynamicAttribute;

/**
 * @mixin Model
 */
trait HasAttributeDefinitions
{
    /**
     * @return MorphMany<DynamicAttribute, $this>
     */
    public function attributes(): MorphMany
    {
        return $this->morphMany(DynamicAttribute::class, 'attributable');
    }
}
