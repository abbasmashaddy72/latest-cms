<?php

declare(strict_types=1);

namespace Modules\CMS\Models;

use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Base\Models\BaseModel;
use Modules\CMS\Services\BlockCatalog;

class BlockType extends BaseModel
{
    use SoftDeletes;

    protected $fillable = [
        'name',
        'block_name',
        'description',
        'is_livewire',
        'is_blade',
        'has_title',
        'has_description',
        'has_button_text',
        'has_url',
        'has_image',
        'has_multiple_images',
        'has_message',
        'has_numeric_data',
        'has_icon',
        'has_cart',
        'has_download_button',
        'has_data_source',
        'has_items_per_row',
        'has_text_alignment',
        'has_slides',
        'has_ratio',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_livewire' => 'boolean',
            'is_blade' => 'boolean',
            'has_title' => 'boolean',
            'has_description' => 'boolean',
            'has_button_text' => 'boolean',
            'has_url' => 'boolean',
            'has_image' => 'boolean',
            'has_multiple_images' => 'boolean',
            'has_message' => 'boolean',
            'has_numeric_data' => 'boolean',
            'has_icon' => 'boolean',
            'has_cart' => 'boolean',
            'has_download_button' => 'boolean',
            'has_data_source' => 'boolean',
            'has_items_per_row' => 'boolean',
            'has_text_alignment' => 'boolean',
            'has_slides' => 'boolean',
            'has_ratio' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    protected function performSaving(): void
    {
        $definition = app(BlockCatalog::class)->definition($this->block_name);

        if ($definition) {
            unset($definition['name'], $definition['description'], $definition['is_active']);
            $this->fill(array_intersect_key($definition, array_flip($this->getFillable())));
        }
    }
}
