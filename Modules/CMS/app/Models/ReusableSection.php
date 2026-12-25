<?php

declare(strict_types=1);

namespace Modules\CMS\Models;

use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Base\Models\BaseModel;
use Modules\CMS\Traits\GeneratesSlug;
use Modules\CMS\Traits\HasSeoMeta;
use Modules\CMS\Traits\PublishedScope;
use Spatie\Translatable\HasTranslations;

class ReusableSection extends BaseModel
{
    use GeneratesSlug;
    use HasSeoMeta;
    use HasTranslations;
    use PublishedScope;
    use SoftDeletes;

    public $translatable = ['title'];

    protected $hidden = ['draft_payload'];

    protected $fillable = [
        'title',
        'slug',
        'slot',
        'status',
        'publish_at',
        'unpublish_at',
    ];

    protected function casts(): array
    {
        return [
            'draft_payload' => 'array',
            'draft_revision' => 'integer',
            'draft_publish_at' => 'immutable_datetime',
            'publish_at' => 'immutable_datetime',
            'unpublish_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return MorphMany<Section, $this>
     */
    public function sections(): MorphMany
    {
        return $this->morphMany(Section::class, 'sectionable')->ordered();
    }

    public function getPublicUrl(): string
    {
        return route('cms.section.show', ['reusable' => $this->slug]);
    }

    protected function shouldLogActivity(): bool
    {
        return true;
    }
}
