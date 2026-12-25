<?php

declare(strict_types=1);

namespace Modules\CMS\Tests\Feature;

use Modules\CMS\Models\BlockType;
use Modules\CMS\Models\Page;
use Modules\CMS\Services\ContentDrafts;
use Modules\CMS\Services\ContentLifecycle;
use Modules\CMS\Services\PublicWebsitePayload;
use Modules\CMS\Tests\Concerns\WebsiteTestCase;
use Symfony\Component\HttpKernel\Exception\HttpException;

class IndependentRevisionsTest extends WebsiteTestCase
{
    public function test_save_reopen_and_publish_preserve_live_attributes_and_owned_relations_until_publish(): void
    {
        $page = Page::create([
            'title' => ['en' => 'Live', 'fr' => 'Publié'],
            'slug' => 'live',
            'status' => 'published',
        ]);
        $type = BlockType::create([
            'name' => 'Text',
            'block_name' => 'rich-text',
            'is_active' => true,
        ]);
        $section = $page->sections()->create([
            'title' => 'Original',
            'background_type' => 'none',
            'combination_type' => '1by1',
            'is_active' => true,
            'blocks' => [],
        ]);
        $service = app(ContentDrafts::class);
        $draft = $service->save($page, [
            'title' => 'New',
            'slug' => 'live',
            'sections' => [[
                'id' => $section->id,
                'title' => 'Changed',
                'is_active' => true,
                'background_type' => 'none',
                'combination_type' => '1by1',
                'blocks' => [[
                    'block_type_id' => $type->id,
                    'data_source' => 'manual',
                    'items' => [['description' => '<p>New body</p>']],
                ]],
            ]],
        ], 0, 'en');
        self::assertSame('Live', $page->fresh()->title);
        self::assertSame('Original', $section->fresh()->title);
        self::assertSame('New', $service->state($draft)['title']['en']);
        self::assertSame('Publié', $draft->draft_payload['title']['fr']);
        $published = $service->publish($draft, 1);
        self::assertSame('New', $published->title);
        self::assertSame('Changed', $published->sections()->sole()->title);
        self::assertNull($published->draft_payload);
        self::assertSame(2, (int) $published->draft_revision);
    }

    public function test_unsaved_preview_renders_current_values_without_writing_records(): void
    {
        $page = Page::create([
            'title' => 'Live',
            'slug' => 'live',
            'status' => 'published',
        ]);
        $before = $page->fresh()->getRawOriginal();
        $copy = app(ContentDrafts::class)->preview($page, ['title' => 'Unsaved', 'sections' => []], 'en');
        self::assertSame('Unsaved', app(PublicWebsitePayload::class)->make($copy, 'page', preview: true)['page']['title']);
        self::assertSame($before, $page->fresh()->getRawOriginal());
        self::assertSame(0, $page->sections()->count());
    }

    public function test_stale_draft_revision_is_rejected(): void
    {
        $page = Page::create([
            'title' => 'Live',
            'slug' => 'live',
            'status' => 'published',
        ]);
        app(ContentDrafts::class)->save($page, ['title' => 'First'], 0, 'en');
        $this->expectException(HttpException::class);
        app(ContentDrafts::class)->save($page, ['title' => 'Stale'], 0, 'en');
    }

    public function test_history_restore_creates_a_draft_and_does_not_roll_back_live_content(): void
    {
        $page = Page::create([
            'title' => 'First',
            'slug' => 'live',
            'status' => 'published',
        ]);
        $version = app(ContentLifecycle::class)->capture($page);
        $page->update(['title' => 'Current']);
        app(ContentLifecycle::class)->restore($page, $version->id);
        self::assertSame('Current', $page->fresh()->title);
        self::assertSame('First', $page->fresh()->draft_payload['title']['en']);
        self::assertSame('published', $page->fresh()->status);
    }

    public function test_scheduling_a_draft_keeps_the_current_revision_public(): void
    {
        $page = Page::create([
            'title' => 'Live',
            'slug' => 'live',
            'status' => 'published',
        ]);
        $draft = app(ContentDrafts::class)->save($page, ['title' => 'Scheduled', 'publish_at' => now()->addHour()->toDateTimeString()], 0, 'en');
        self::assertTrue(Page::published()->whereKey($page->id)->exists());
        self::assertSame('Live', $page->fresh()->title);
        $this->travel(2)->hours();
        app(ContentLifecycle::class)->publishDue();
        self::assertSame('Scheduled', $page->fresh()->title);
    }

    public function test_disabled_sections_and_blocks_stay_in_draft_but_are_not_public(): void
    {
        $page = Page::create([
            'title' => 'Live',
            'slug' => 'live',
            'status' => 'published',
        ]);
        $type = BlockType::create([
            'name' => 'Text',
            'block_name' => 'rich-text',
            'is_active' => true,
        ]);
        $section = [
            'title' => 'Hidden',
            'is_active' => false,
            'background_type' => 'none',
            'combination_type' => '1by1',
            'blocks' => [['block_type_id' => $type->id, 'is_active' => false]],
        ];
        $draft = app(ContentDrafts::class)->save($page, ['sections' => [$section]], 0, 'en');
        $page = app(ContentDrafts::class)->publish($draft, 1);
        self::assertSame(1, $page->sections()->count());
        self::assertSame([], app(PublicWebsitePayload::class)->make($page, 'page')['page']['sections']);
    }
}
