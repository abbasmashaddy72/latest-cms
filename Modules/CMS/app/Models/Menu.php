<?php

declare(strict_types=1);

namespace Modules\CMS\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Base\Models\BaseModel;
use Modules\CMS\Enums\MenuTypeEnum;
use Modules\CMS\Traits\OrderableScope;
use Spatie\Translatable\HasTranslations;

class Menu extends BaseModel
{
    use HasTranslations;
    use OrderableScope;
    use SoftDeletes;

    public $translatable = [
        'name',
        'url',
    ];

    protected $fillable = [
        'parent_id',
        'name',
        'url',
        'is_external',
        'type',
        'icon',
        'order',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_external' => 'boolean',
            'type' => MenuTypeEnum::class,
            'order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    protected function performSaving(): void
    {
        if ($this->parent_id) {
            $parentMenu = self::find($this->parent_id);

            if ($parentMenu) {
                $parentMenu->update(['url' => '#']);
            }
        }

        if ($this->getAttribute('order') === null || $this->order === 0) {
            if ($this->parent_id) {
                $this->order = self::where('parent_id', $this->parent_id)->max('order') + 1;
            } else {
                $maxOrder = self::whereNull('parent_id')->where('type', $this->type)->max('order');
                $this->order = $maxOrder !== null ? $maxOrder + 1 : 1;
            }
        }
    }

    /**
     * @return BelongsTo<self, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * @return HasMany<self, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    protected function shouldLogActivity(): bool
    {
        return true;
    }
}
