<?php

declare(strict_types=1);

namespace Modules\CMS\Database\Seeders\Demo;

use Modules\Base\Support\PrivateStorage;
use Modules\CMS\Models\BlockType;
use Modules\CMS\Models\Collection;
use Modules\CMS\Services\BlockCatalog;
use Modules\CMS\Services\ReferenceFixtures;
use Modules\Tenant\DemoData\DemoSeeder;
use Modules\Tenant\DemoData\DemoValues;

class CollectionsSeeder extends DemoSeeder
{
    public function run(): void
    {
        foreach (app(BlockCatalog::class)->definitions() as $definition) {
            if ($definition['block_name'] === 'form') {
                continue;
            }
            $type = BlockType::query()
                ->where('block_name', $definition['block_name'])
                ->where('is_active', true)
                ->first();

            if (! $type) {
                continue;
            }
            $examples = app(ReferenceFixtures::class)->collections($type->block_name);

            foreach (array_slice($examples, 0, min(3, DemoValues::count('cms_items', 3))) as $index => $example) {
                $legacyName = 'Demo ' . DemoValues::prefix() . ' ' . $type->block_name . ' ' . ($index + 1);
                if (Collection::withTrashed()->where('name', $legacyName)->where('block_type_id', $type->id)->exists()) {
                    continue;
                }
                $example['name'] = 'Insurance guide: ' . $example['title'];
                $example['is_active'] = true;
                $item = Collection::withTrashed()->firstOrCreate(['name' => $example['name'], 'block_type_id' => $type->id], $example);

                if ($item->wasRecentlyCreated && $definition['has_image']) {
                    $image = public_path('assets/images/hero-bg.jpg');

                    if (is_file($image)) {
                        $item->addMedia($image)->preservingOriginal()->usingName('Insurance demonstration artwork')->toMediaCollection($definition['has_multiple_images'] ? 'images' : 'image', PrivateStorage::disk());
                    }
                }
            }
        }
    }
}
