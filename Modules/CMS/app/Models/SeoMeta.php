<?php

declare(strict_types=1);

namespace Modules\CMS\Models;

use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Base\Models\BaseModel;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\Translatable\HasTranslations;

class SeoMeta extends BaseModel implements HasMedia
{
    use HasTranslations;
    use InteractsWithMedia;
    use SoftDeletes;

    public $translatable = [
        'title',
        'description',
    ];

    protected $fillable = [
        'seoable_type',
        'seoable_id',
        'title',
        'description',
        'indexable',
        'canonical_path',
        'image_path',
    ];

    protected function casts(): array
    {
        return ['indexable' => 'boolean'];
    }

    /**
     * @return MorphTo<Page|Post|Category|ReusableSection, $this>
     */
    public function seoable(): MorphTo
    {
        /** @var MorphTo<Page|Post|Category|ReusableSection, $this> $relation */
        $relation = $this->morphTo();

        return $relation;
    }
}
