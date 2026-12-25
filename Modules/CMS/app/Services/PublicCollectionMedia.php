<?php

declare(strict_types=1);

namespace Modules\CMS\Services;

use Modules\CMS\Models\Category;
use Modules\CMS\Models\Collection;
use Modules\CMS\Models\Hero;
use Modules\CMS\Models\Page;
use Modules\CMS\Models\Post;
use Modules\CMS\Models\ReusableSection;
use Modules\CMS\Models\Section;
use Modules\Base\Contracts\ModuleAccess;

class PublicCollectionMedia
{
    public function allows(Collection $collection): bool
    {
        if (! Collection::query()->whereKey($collection->getKey())->where('is_active', true)->exists() || ! app(ModuleAccess::class)->decide('cms')->allowed()) {
            return false;
        }

        foreach (Hero::query()
            ->whereHas('page', fn ($q) => $q->published())
            ->orderBy('id')
            ->limit(2000)
            ->cursor() as $hero) {
            if (in_array((string) $collection->getKey(), array_map('strval', $hero->collection_ids ?? []), true)) {
                return true;
            }
        }

        foreach (Section::query()
            ->where('is_active', true)
            ->whereHasMorph('sectionable', [Page::class, Post::class, Category::class, ReusableSection::class], fn ($q) => $q->published())
            ->orderBy('id')
            ->limit(2000)
            ->cursor() as $section) {
            foreach (app(BlockSchema::class)->normalize($section->blocks ?? []) as $block) {
                if (! $block['is_active']) {
                    continue;
                }

                if ($block['data_source'] === 'collection_query' && (int) $collection->block_type_id === $block['block_type_id']
                    && Collection::query()
                        ->where('is_active', true)
                        ->where('block_type_id', $block['block_type_id'])
                        ->orderBy($block['sort'], $block['direction'])
                        ->limit($block['limit'])
                        ->get()
                        ->contains('id', $collection->id)) {
                    return true;
                }

                if (in_array((string) $collection->getKey(), array_map('strval', $block['collection_ids'] ?? []), true)) {
                    return true;
                }
            }
        }

        return false;
    }
}
