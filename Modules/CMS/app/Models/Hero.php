<?php

declare(strict_types=1);

namespace Modules\CMS\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Base\Models\BaseModel;
use Modules\CMS\Enums\HeroTypeEnum;
use Modules\CMS\Enums\TextAlignmentTypeEnum;

class Hero extends BaseModel
{
    use SoftDeletes;

    protected $fillable = [
        'page_id',
        'type',
        'video_url',
        'description_position',
        'collection_ids',
    ];

    protected function casts(): array
    {
        return [
            'type' => HeroTypeEnum::class,
            'description_position' => TextAlignmentTypeEnum::class,
            'collection_ids' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Page, $this>
     */
    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class)->published();
    }
}
