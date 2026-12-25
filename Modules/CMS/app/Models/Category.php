<?php

declare(strict_types=1);

namespace Modules\CMS\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Base\Models\BaseModel;
use Modules\CMS\Traits\GeneratesSlug;
use Modules\CMS\Traits\HasSeoMeta;
use Modules\CMS\Traits\PublishedScope;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\Translatable\HasTranslations;

class Category extends BaseModel implements HasMedia
{
    use GeneratesSlug;
    use HasSeoMeta;
    use HasTranslations;
    use InteractsWithMedia;
    use PublishedScope;
    use SoftDeletes;

    public $translatable = [
        'title',
        'description',
        'message',
    ];

    protected $hidden = ['draft_payload'];

    protected $fillable = [
        'attachments',
        'parent_id',
        'title',
        'slug',
        'message',
        'description',
        'is_page',
        'has_sections',
        'has_comments',
        'status',
        'publish_at',
        'unpublish_at',
    ];

    protected function casts(): array
    {
        return [
            'draft_payload' => 'array',
            'attachments' => 'array',
            'draft_revision' => 'integer',
            'draft_publish_at' => 'immutable_datetime',
            'publish_at' => 'immutable_datetime',
            'unpublish_at' => 'immutable_datetime',
            'is_page' => 'boolean',
            'has_sections' => 'boolean',
            'has_comments' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id', 'id')->published();
    }

    /**
     * @return HasMany<self, $this>
     */
    public function childs(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id', 'id')->published();
    }

    /**
     * @return MorphMany<Section, $this>
     */
    public function sections(): MorphMany
    {
        return $this->morphMany(Section::class, 'sectionable')->ordered();
    }

    /**
     * @return MorphMany<Comment, $this>
     */
    public function comments(): MorphMany
    {
        return $this->morphMany(Comment::class, 'commentable');
    }

    public function getPublicUrl(): string
    {
        return route('category.show', $this);
    }

    protected function shouldLogActivity(): bool
    {
        return true;
    }
}
