<?php

declare(strict_types=1);

namespace Modules\Base\Traits;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphOne;
use Modules\Base\Models\DynamicAttributeValue;

/**
 * @mixin Model
 */
trait HasDynamicAttributes
{
    /**
     * @return MorphOne<DynamicAttributeValue, $this>
     */
    public function attributeValues(): MorphOne
    {
        return $this->morphOne(DynamicAttributeValue::class, 'valuable');
    }
}
