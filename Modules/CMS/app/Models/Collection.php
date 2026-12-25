<?php

declare(strict_types=1);

namespace Modules\CMS\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Validation\ValidationException;
use Modules\Base\Models\BaseModel;
use Modules\CMS\Services\BlockCatalog;
use Modules\CMS\Traits\OrderableScope;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\Translatable\HasTranslations;

class Collection extends BaseModel implements HasMedia
{
    use HasTranslations;
    use InteractsWithMedia;
    use OrderableScope;
    use SoftDeletes;

    public $translatable = [
        'title',
        'description',
        'button_text',
        'url',
        'message',
    ];

    protected $fillable = [
        'block_type_id',
        'name',
        'title',
        'description',
        'button_text',
        'url',
        'message',
        'numeric_data',
        'icon',
        'order',
        'is_active',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    protected function performSaving(): void
    {
        $type = BlockType::query()
            ->whereKey($this->block_type_id)
            ->where('is_active', true)
            ->first();

        if (! $type || ! app(BlockCatalog::class)->definition($type->block_name)) {
            throw ValidationException::withMessages(['block_type_id' => 'Select a supported active block type.']);
        }

        foreach ([
            'title' => 150,
            'description' => 131072,
            'button_text' => 150,
            'url' => 2048,
            'message' => 10000,
        ] as $field => $maximum) {
            foreach ($this->getTranslations($field) as $value) {
                if (! is_string($value) || mb_strlen($value) > $maximum) {
                    throw ValidationException::withMessages([$field => 'This content exceeds the supported size.']);
                }
            }
        }
    }

    /**
     * @return BelongsTo<BlockType, $this>
     */
    public function blockType(): BelongsTo
    {
        return $this->belongsTo(BlockType::class);
    }

    protected function shouldLogActivity(): bool
    {
        return true;
    }
}
