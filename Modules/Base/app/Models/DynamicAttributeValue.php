<?php

declare(strict_types=1);

namespace Modules\Base\Models;

use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class DynamicAttributeValue extends BaseModel
{
    use SoftDeletes;

    protected $fillable = [
        'valuable_type',
        'valuable_id',
        'attributes',
    ];

    protected function casts(): array
    {
        return ['attributes' => 'array'];
    }

    public function valuable(): MorphTo
    {
        return $this->morphTo();
    }
}
