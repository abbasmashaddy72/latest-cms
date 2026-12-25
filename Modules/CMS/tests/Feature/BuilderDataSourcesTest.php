<?php

declare(strict_types=1);

namespace Modules\CMS\Tests\Feature;

use Modules\CMS\Database\Seeders\BlockTypeSeeder;
use Modules\CMS\Models\BlockType;
use Modules\CMS\Models\Collection;
use Modules\CMS\Models\Page;
use Modules\CMS\Services\ContentDrafts;
use Modules\CMS\Services\DataSources;
use Modules\CMS\Services\PublicWebsitePayload;
use Modules\CMS\Tests\Concerns\WebsiteTestCase;

class BuilderDataSourcesTest extends WebsiteTestCase
{
    public function test_registered_queries_expose_published_cms_records_only(): void
    {
        Page::create([
            'title' => 'Public',
            'slug' => 'public',
            'status' => 'published',
        ]);
        Page::create([
            'title' => 'Private',
            'slug' => 'private',
            'status' => 'draft',
        ]);
        self::assertSame(['Public'], app(DataSources::class)
            ->records('pages')
            ->pluck('title')
            ->all());
        self::assertCount(0, app(DataSources::class)->records('Modules\\IAM\\Models\\CentralUser'));
    }

    public function test_select_options_keep_translated_labels_and_exclude_drafts(): void
    {
        $published = Page::create([
            'title' => ['en' => 'Public', 'fr' => 'Publié'],
            'slug' => 'public',
            'status' => 'published',
        ]);
        $draft = Page::create([
            'title' => ['en' => 'Public draft', 'fr' => 'Brouillon'],
            'slug' => 'private',
            'status' => 'draft',
        ]);
        app()->setLocale('fr');

        self::assertSame([$published->id => 'Publié'], app(DataSources::class)->selectOptions('pages', 'Public', [$published->id, $draft->id]));
    }

    public function test_collection_order_matches_selected_record_order(): void
    {
        $page = Page::create([
            'title' => 'Public',
            'slug' => 'public',
            'status' => 'published',
        ]);
        $type = BlockType::create([
            'name' => 'Cards',
            'block_name' => 'card.top',
            'is_active' => true,
        ]);
        $a = Collection::create([
            'name' => 'A',
            'title' => 'A',
            'block_type_id' => $type->id,
            'is_active' => true,
        ]);
        $b = Collection::create([
            'name' => 'B',
            'title' => 'B',
            'block_type_id' => $type->id,
            'is_active' => true,
        ]);
        $page->sections()->create([
            'is_active' => true,
            'background_type' => 'none',
            'combination_type' => '1by1',
            'blocks' => [['block_type_id' => $type->id, 'collection_ids' => [$b->id, $a->id]]],
        ]);
        self::assertSame(['B', 'A'], array_column(app(PublicWebsitePayload::class)->make($page, 'page')['page']['sections'][0]['blocks'][0]['items'], 'title'));
    }

    public function test_duplicated_section_ids_become_independent_owned_rows(): void
    {
        $page = Page::create([
            'title' => 'Public',
            'slug' => 'public',
            'status' => 'published',
        ]);
        $section = $page->sections()->create([
            'title' => 'One',
            'is_active' => true,
            'background_type' => 'none',
            'combination_type' => '1by1',
            'blocks' => [],
        ]);
        $state = $section->attributesToArray();
        $draft = app(ContentDrafts::class)->save($page, ['sections' => [$state, $state]], 0, 'en');
        app(ContentDrafts::class)->publish($draft, 1);
        self::assertSame(2, $page->sections()->count());
        self::assertSame([1, 2], $page->sections()->pluck('order')->all());
    }

    public function test_registry_metadata_does_not_become_database_columns_or_overwrite_custom_labels(): void
    {
        $this->seed(BlockTypeSeeder::class);
        $type = BlockType::where('block_name', 'card.top')->sole();
        $type->update(['name' => 'Product card', 'description' => 'Our preferred label']);
        $this->seed(BlockTypeSeeder::class);
        self::assertSame('Product card', $type->fresh()->name);
        self::assertSame('Our preferred label', $type->fresh()->description);
        self::assertArrayNotHasKey('component', $type->getAttributes());
        self::assertCount(21, BlockType::all());
    }

    public function test_accordion_ignores_inapplicable_grid_and_carousel_options(): void
    {
        $page = Page::create([
            'title' => 'Answers',
            'slug' => 'answers',
            'status' => 'published',
        ]);
        $type = BlockType::create([
            'name' => 'Answers',
            'block_name' => 'accordion',
            'is_active' => true,
        ]);
        $page->sections()->create([
            'is_active' => true,
            'background_type' => 'none',
            'combination_type' => '1by1',
            'blocks' => [[
                'block_type_id' => $type->id,
                'data_source' => 'manual',
                'items_per_row' => 4,
                'has_slides' => true,
                'items' => [['title' => 'Question', 'description' => '<p>Answer</p>']],
            ]],
        ]);
        $block = app(PublicWebsitePayload::class)->make($page, 'page')['page']['sections'][0]['blocks'][0];
        self::assertSame(1, $block['columns']);
        self::assertFalse($block['slides']);
        self::assertSame('Question', $block['items'][0]['title']);
    }
}
