<?php

declare(strict_types=1);

namespace Modules\CMS\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Modules\CMS\Filament\Resources\CollectionResource;
use Modules\CMS\Models\BlockType;
use Modules\CMS\Models\Collection;
use Modules\CMS\Models\Page;
use Modules\CMS\Services\ContentPreview;
use Modules\CMS\Services\SmartImage;
use Modules\IAM\Models\CentralUser;
use Modules\Tenant\Permissions\CentralPermissionSynchronizer;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\TestRecordSeeder;
use Tests\TestCase;

class CmsImageContractTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'activitylog.enabled' => false,
            'cache.default' => 'array',
            'tenancy.central_domains' => ['localhost'],
        ]);
        Storage::fake('local');
    }

    public function test_original_media_url_uses_the_owned_checked_route(): void
    {
        [, , $media] = $this->fixture();
        self::assertStringContainsString('/cms-media/' . $media->id . '/', $media->getUrl());
        self::assertStringNotContainsString('/storage/', $media->getUrl());
    }

    public function test_collection_resource_eager_loads_the_owned_media_relation(): void
    {
        [, $item, $media] = $this->fixture();
        $record = CollectionResource::getEloquentQuery()->whereKey($item->id)->firstOrFail();

        self::assertTrue($record->relationLoaded('media'));
        self::assertSame($media->id, $record->getFirstMedia('image')->id);
    }

    public function test_rendition_resizes_bytes_and_preserves_intrinsic_layout_ratio(): void
    {
        [, , $media] = $this->fixture();
        $images = app(SmartImage::class);
        $attributes = $images->attributes($media, 'card');
        self::assertSame(960, $attributes['width']);
        self::assertSame(720, $attributes['height']);
        $bytes = $images->variant($media, 640, 'card', 'jpg');
        $size = getimagesizefromstring($bytes);
        self::assertSame(640, $size[0]);
        self::assertSame(480, $size[1]);
    }

    public function test_revoked_publication_is_checked_before_cached_bytes_are_returned(): void
    {
        [$page, , $media] = $this->fixture();
        app(SmartImage::class)->variant($media, 640, 'card', 'jpg');
        $page->update(['status' => 'draft']);
        $this->expectException(HttpException::class);
        app(SmartImage::class)->variant($media->fresh(), 640, 'card', 'jpg');
    }

    public function test_unbounded_transform_is_rejected(): void
    {
        [, , $media] = $this->fixture();
        $this->expectException(HttpException::class);
        app(SmartImage::class)->variant($media, 100000, 'card', 'jpg');
    }

    public function test_signed_preview_is_invalidated_when_saved_content_changes(): void
    {
        app(CentralPermissionSynchronizer::class)->sync();
        $actor = TestRecordSeeder::create(CentralUser::class, []);
        $actor->givePermissionTo(['view_page', 'update_page']);
        $this->actingAs($actor, 'web');
        $page = Page::create([
            'title' => 'Draft',
            'slug' => 'draft',
            'status' => 'draft',
        ]);
        $url = app(ContentPreview::class)->url($page);
        $request = Request::create($url);
        self::assertTrue(app(ContentPreview::class)->allows($request, $page));
        $page->update(['title' => 'Changed']);
        self::assertFalse(app(ContentPreview::class)->allows($request, $page));
    }

    public function test_legacy_smart_provider_routes_are_absent(): void
    {
        self::assertFalse(app('router')->has('images'));
        self::assertFalse(app('router')->has('downloads'));
    }

    private function fixture(): array
    {
        $type = BlockType::create([
            'name' => 'Card',
            'block_name' => 'card.top',
            'is_active' => true,
        ]);
        $item = Collection::create([
            'block_type_id' => $type->id,
            'name' => 'Reference',
            'title' => 'Reference',
            'is_active' => true,
        ]);
        $page = Page::create([
            'title' => 'Published',
            'slug' => 'published',
            'status' => 'published',
        ]);
        $page->sections()->create([
            'is_active' => true,
            'order' => 1,
            'background_type' => 'none',
            'combination_type' => '1by1',
            'blocks' => [['block_type_id' => $type->id, 'collection_ids' => [$item->id]]],
        ]);
        $media = $item->addMedia(UploadedFile::fake()->image('reference.jpg', 1200, 800))->toMediaCollection('image', 'local');

        return [$page, $item, $media];
    }
}
