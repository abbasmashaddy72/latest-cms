<?php

declare(strict_types=1);

namespace Modules\CMS\Database\Seeders\Demo;

use Modules\Base\Support\PrivateStorage;
use Modules\CMS\Models\BlockType;
use Modules\CMS\Models\Collection;
use Modules\CMS\Models\Page;
use Modules\CMS\Services\BlockCatalog;
use Modules\CMS\Services\ReferenceFixtures;
use Modules\Tenant\DemoData\DemoProvenance;
use Modules\Tenant\DemoData\DemoSeeder;

class ReferenceWebsiteSeeder extends DemoSeeder
{
    public function run(): void
    {
        abort_unless(! app()->isProduction() && config('cms.references.enabled'), 403, 'Reference fixtures require a non-production environment with CMS reference mode enabled.');
        abort_unless(BlockType::query()->exists(), 409, 'Run the CMS system seeder before reference fixtures.');
        $page = Page::firstOrCreate(['slug' => 'cms-reference-blocks'], [
            'title' => 'Insure360 website reference',
            'status' => 'published',
            'is_front_page' => false,
            'is_reference' => true,
        ]);
        abort_unless($page->is_reference && ($page->wasRecentlyCreated || app(DemoProvenance::class)->owns($page)), 409, 'The reserved reference slug belongs to other content.');

        foreach (app(BlockCatalog::class)->definitions() as $definition) {
            $type = BlockType::where('block_name', $definition['block_name'])->where('is_active', true)->firstOrFail();
            $ids = [];

            foreach (app(ReferenceFixtures::class)->collections($definition['block_name']) as $attributes) {
                $item = Collection::firstOrCreate(['name' => $attributes['name'], 'block_type_id' => $type->getKey()], $attributes);

                if ($item->wasRecentlyCreated && $definition['has_image'] && $item->media()->count() === 0) {
                    $file = public_path('assets/images/hero-bg.jpg');
                    abort_unless(is_file($file), 409, 'The project reference image is missing.');
                    $item->addMedia($file)->preservingOriginal()->usingName('Project reference artwork')->toMediaCollection($definition['has_multiple_images'] ? 'images' : 'image', PrivateStorage::disk());
                }
                $ids[] = $item->getKey();
            }
            $page->sections()->firstOrCreate(['title->en' => $definition['name']], [
                'title' => ['en' => $definition['name']],
                'message' => $definition['description'],
                'background_type' => 'none',
                'combination_type' => '1by1',
                'is_active' => true,
                'order' => array_search($definition['block_name'], config('cms.blocks'), true) + 1,
                'blocks' => [[
                    'schema_version' => 1,
                    'block_type_id' => $type->getKey(),
                    'data_source' => 'collection',
                    'collection_ids' => $ids,
                    'items_per_row' => 3,
                    'alignment' => 'left',
                    'ratio' => '16/9',
                    'has_slides' => false,
                ]],
            ]);
        }
    }
}
