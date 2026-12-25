<?php

declare(strict_types=1);

namespace Modules\CMS\Services;

use Modules\CMS\Models\BlockType;

class BlockCatalog
{
    public const ICONS = [
        'ri-shield-check-line',
        'ri-heart-pulse-line',
        'ri-car-line',
        'ri-team-line',
        'ri-customer-service-2-line',
        'ri-map-pin-line',
        'ri-mail-line',
        'ri-phone-line',
        'ri-star-fill',
        'ri-check-line',
    ];

    public function definitions(): array
    {
        return require module_path('CMS', 'config/block-contracts.php');
    }

    public function selectorOptions(): array
    {
        $options = [];

        foreach (BlockType::query()
            ->where('is_active', true)
            ->whereIn('block_name', config('cms.blocks'))
            ->get() as $type) {
            $name = $type->block_name;
            $definition = $this->definition($name);
            $category = $definition['category'];
            $icon = $definition['selector_icon'];
            $options[__('cms::labels.website.' . $category)][$type->id] = '<span class="inline-flex items-center gap-2">'
                . svg('heroicon-o-' . $icon, 'h-5 w-5')->toHtml() . '<strong>' . e($type->name) . '</strong></span><br><small>' . e($type->description) . '</small>';
        }

        return $options;
    }

    public function definition(?string $name): ?array
    {
        foreach ($this->definitions() as $definition) {
            if ($definition['block_name'] === $name && in_array($name, config('cms.blocks', []), true)) {
                return $definition;
            }
        }

        return null;
    }

    public function supports(int|string|null $typeId, string $flag): bool
    {
        if (! $typeId) {
            return false;
        }
        $name = BlockType::query()
            ->where('is_active', true)
            ->whereKey($typeId)
            ->value('block_name');

        return (bool) ($this->definition($name)[$flag] ?? false);
    }

    public function forType(int|string|null $typeId): ?array
    {
        if (! $typeId) {
            return null;
        }

        return $this->definition(BlockType::query()
            ->where('is_active', true)
            ->whereKey($typeId)
            ->value('block_name'));
    }

    public function sourceOptions(int|string|null $typeId): array
    {
        $labels = [
            'manual' => 'manual',
            'collection' => 'selected_collections',
            'collection_query' => 'collection_query',
            'model' => 'model_data',
        ];
        $sources = $this->forType($typeId)['sources'] ?? [];

        return array_combine($sources, array_map(fn (string $source): string => __('cms::labels.website.' . $labels[$source]), $sources));
    }

    public function modelAllowed(string $name): bool
    {
        return in_array('model', $this->definition($name)['sources'] ?? [], true);
    }
}
