<?php

declare(strict_types=1);

namespace Modules\CMS\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Base\Models\BaseModel;
use Modules\CMS\Traits\GeneratesSlug;
use Modules\CMS\Traits\HasSeoMeta;
use Modules\CMS\Traits\PublishedScope;
use Spatie\Translatable\HasTranslations;

class Page extends BaseModel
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
        'status',
        'publish_at',
        'unpublish_at',
        'is_front_page',
        'is_reference',
        'has_comments',
        'has_reels',
    ];

    protected function casts(): array
    {
        return [
            'draft_payload' => 'array',
            'draft_revision' => 'integer',
            'draft_publish_at' => 'immutable_datetime',
            'publish_at' => 'immutable_datetime',
            'unpublish_at' => 'immutable_datetime',
            'is_front_page' => 'boolean',
            'is_reference' => 'boolean',
            'has_comments' => 'boolean',
            'has_reels' => 'boolean',
        ];
    }

    protected function performCreating(): void
    {
        if ($this->is_front_page) {
            self::removeCurrentFrontPage();
        }
    }

    protected function performUpdating(): void
    {
        if ($this->is_front_page) {
            self::removeCurrentFrontPage($this->id);
        }
    }

    /**
     * @return HasOne<Hero, $this>
     */
    public function hero(): HasOne
    {
        return $this->hasOne(Hero::class);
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
        return $this->is_front_page ? route('welcome') : route('page.show', $this);
    }

    /**
     * @param Builder<static> $query
     */
    public function scopeIsHomePage(Builder $query): Model
    {
        return $query->where('is_front_page', true)->firstOrFail();
    }

    protected static function removeCurrentFrontPage(?int $exceptId = null): void
    {
        $oldFrontPage = self::where('is_front_page', true);

        if ($exceptId) {
            $oldFrontPage->where('id', '!=', $exceptId);
        }
        $oldFrontPage->update(['is_front_page' => false]);
    }

    protected function shouldLogActivity(): bool
    {
        return true;
    }
}
