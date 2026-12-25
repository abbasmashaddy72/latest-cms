<?php

declare(strict_types=1);

namespace Modules\CMS\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Validation\ValidationException;
use Modules\Base\Models\BaseModel;
use Modules\CMS\Enums\BackgroundAbstractEnum;
use Modules\CMS\Enums\CombinationTypeEnum;
use Modules\CMS\Services\BlockCatalog;
use Modules\CMS\Services\BlockSchema;
use Modules\CMS\Support\VisualControls;
use Modules\CMS\Traits\OrderableScope;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\Translatable\HasTranslations;

/**
 * @property int|null $reusable_section_id
 */
class Section extends BaseModel implements HasMedia
{
    use HasTranslations;
    use InteractsWithMedia;
    use OrderableScope;
    use SoftDeletes;

    public $translatable = [
        'title',
        'message',
    ];

    protected $fillable = [
        'reusable_section_id',
        'sectionable_type',
        'sectionable_id',
        'background_type',
        'background_color',
        'background_abstract',
        'combination_type',
        'title',
        'message',
        'is_active',
        'order',
        'blocks',
        'appearance',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'blocks' => 'array',
            'appearance' => 'array',
            'background_abstract' => BackgroundAbstractEnum::class,
            'combination_type' => CombinationTypeEnum::class,
        ];
    }

    protected function performSaving(): void
    {
        if ($this->reusable_section_id) {
            if ($this->sectionable instanceof ReusableSection || ! ReusableSection::published()->whereKey($this->reusable_section_id)->exists()) {
                throw ValidationException::withMessages(['reusable_section_id' => 'Choose a published reusable section. Nested references are unsupported.']);
            }
        }
        validator($this->appearance ?? [], ['visibility' => 'nullable|in:all,desktop,mobile'])->validate();
        VisualControls::validate($this->appearance ?? []);
        $this->blocks = app(BlockSchema::class)->normalize($this->blocks ?? [], true);
        $types = BlockType::query()
            ->where('is_active', true)
            ->whereIn('id', array_column($this->blocks, 'block_type_id'))
            ->pluck('block_name', 'id');
        $ids = collect($this->blocks)
            ->pluck('collection_ids')
            ->flatten()
            ->unique()
            ->all();
        $items = Collection::query()
            ->where('is_active', true)
            ->whereIn('id', $ids)
            ->pluck('block_type_id', 'id');

        foreach ($this->blocks as $block) {
            if (! in_array($types->get($block['block_type_id']), config('cms.blocks', []), true)) {
                throw ValidationException::withMessages(['blocks' => 'A selected block type is unavailable.']);
            }

            if ($block['data_source'] === 'model' && ! app(BlockCatalog::class)->modelAllowed($types->get($block['block_type_id']))) {
                throw ValidationException::withMessages(['blocks' => 'This block requires collection content.']);
            }

            if ($block['data_source'] === 'collection') {
                foreach ($block['collection_ids'] as $id) {
                    if ((int) $items->get($id) !== $block['block_type_id']) {
                        throw ValidationException::withMessages(['blocks' => 'A collection item is unavailable or belongs to another block type.']);
                    }
                }
            }
        }
    }

    /**
     * @return MorphTo<Page|Post|Category|ReusableSection, $this>
     */
    public function sectionable(): MorphTo
    {
        /** @var MorphTo<Page|Post|Category|ReusableSection, $this> $relation */
        $relation = $this->morphTo();

        return $relation;
    }

    /**
     * @return BelongsTo<ReusableSection, $this>
     */
    public function reusableSection(): BelongsTo
    {
        return $this->belongsTo(ReusableSection::class);
    }
}
