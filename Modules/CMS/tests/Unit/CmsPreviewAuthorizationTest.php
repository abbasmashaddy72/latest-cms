<?php

declare(strict_types=1);

namespace Modules\CMS\Tests\Unit;

use Modules\CMS\Models\BlockType;
use Modules\CMS\Models\Page;
use Modules\CMS\Services\ContentDrafts;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class CmsPreviewAuthorizationTest extends TestCase
{
    public function test_non_content_models_are_rejected_before_previewing(): void
    {
        try {
            app(ContentDrafts::class)->preview(new BlockType, ['title' => 'Unsupported'], 'en');
            self::fail('A non-content model entered the website preview pipeline.');
        } catch (HttpException $exception) {
            self::assertSame(422, $exception->getStatusCode());
        }
    }

    public function test_guest_cannot_preview_unsaved_content(): void
    {
        config(['cms.enabled' => true]);
        $this->expectException(HttpException::class);
        app(ContentDrafts::class)->preview(new Page, ['title' => 'Private'], 'en');
    }

    public function test_disabled_module_cannot_preview(): void
    {
        config(['cms.enabled' => false]);
        $this->expectException(HttpException::class);
        app(ContentDrafts::class)->preview(new Page, ['title' => 'Private'], 'en');
    }
}
