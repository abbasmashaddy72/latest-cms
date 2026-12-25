<?php

declare(strict_types=1);

namespace Modules\Base\Models;

use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Base\Enums\AttributeTypeEnum;

class DynamicAttribute extends BaseModel
{
    use SoftDeletes;

    protected $fillable = [
        'attributable_type',
        'attributable_id',
        'name',
        'type',
        'is_repeater',
        'is_required',
        'display_order',
        'options',
    ];

    protected function casts(): array
    {
        return [
            'type' => AttributeTypeEnum::class,
            'is_repeater' => 'boolean',
            'is_required' => 'boolean',
            'display_order' => 'integer',
            'options' => 'array',
        ];
    }

    public function attributable(): MorphTo
    {
        return $this->morphTo();
    }

    protected function shouldLogActivity(): bool
    {
        return true;
    }
}
