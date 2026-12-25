<?php

declare(strict_types=1);

namespace Modules\CMS\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Base\Models\BaseModel;
use Modules\CMS\Traits\GeneratesSlug;
use Modules\CMS\Traits\HasSeoMeta;
use Modules\CMS\Traits\PublishedScope;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\Translatable\HasTranslations;

class Post extends BaseModel implements HasMedia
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
        'category_id',
        'title',
        'slug',
        'message',
        'description',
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
            'has_sections' => 'boolean',
            'has_comments' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Category, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'category_id')->published();
    }

    /**
     * @return MorphMany<Comment, $this>
     */
    public function comments(): MorphMany
    {
        return $this->morphMany(Comment::class, 'commentable');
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
        return route('post.show', $this);
    }

    protected function shouldLogActivity(): bool
    {
        return true;
    }
}
