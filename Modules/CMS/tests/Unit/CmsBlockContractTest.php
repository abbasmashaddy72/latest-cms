<?php

declare(strict_types=1);

namespace Modules\CMS\Tests\Unit;

use Illuminate\Validation\ValidationException;
use Modules\CMS\DTOs\BlockItem;
use Modules\CMS\Services\BlockCatalog;
use Modules\CMS\Services\BlockPresentation;
use Modules\CMS\Services\BlockSchema;
use Modules\CMS\Services\ReferenceFixtures;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CmsBlockContractTest extends TestCase
{
    public static function unsafeEmbeds(): array
    {
        return [
            ['http://www.youtube.com/watch?v=aqz-KE-bpKQ', 'video'],
            ['https://www.youtube.com@hostile.test/watch?v=aqz-KE-bpKQ', 'video'],
            ['https://127.0.0.1/map', 'map'],
            ['https://www.google.com/search?q=maps', 'map'],
            ['https://www.youtube.com:444/watch?v=aqz-KE-bpKQ', 'video'],
            ['https://www.openstreetmap.org/user/account', 'map'],
            ['https://www.google.com/maps/embed-hostile', 'map'],
        ];
    }

    public function test_every_owned_block_has_a_renderer_and_collection_fixture(): void
    {
        $catalogue = app(BlockCatalog::class)->definitions();
        self::assertCount(21, $catalogue);

        foreach ($catalogue as $definition) {
            self::assertContains($definition['block_name'], config('cms.blocks'));
            self::assertFileExists(module_path('CMS', 'resources/assets/js/vue/blocks/' . $definition['component']));
            self::assertFalse($definition['is_blade']);
            self::assertFalse($definition['is_livewire']);
            self::assertNotEmpty($definition['category']);
            self::assertSame(in_array('model', $definition['sources'], true), app(BlockCatalog::class)->modelAllowed($definition['block_name']));
            self::assertNotEmpty(app(ReferenceFixtures::class)->collections($definition['block_name']));
            self::assertFalse($definition['has_cart']);
        }
    }

    public function test_new_blocks_have_explicit_capabilities_instead_of_inheriting_a_card(): void
    {
        $catalog = app(BlockCatalog::class);
        self::assertFalse($catalog->definition('form')['has_image']);
        self::assertFalse($catalog->definition('form')['has_data_source']);
        self::assertTrue($catalog->definition('pricing')['has_numeric_data']);
        self::assertFalse($catalog->definition('pricing')['has_download_button']);
        self::assertTrue($catalog->definition('buttons')['has_url']);
        self::assertFalse($catalog->definition('buttons')['has_image']);
        self::assertCount(16, array_filter($catalog->definitions(), fn (array $definition): bool => $definition['legacy_view'] !== null));
    }

    public function test_presentation_excludes_unsupported_fields_and_staged_media(): void
    {
        $item = new BlockItem(1, 'Internal', 'Hidden title', '<p>Body</p>', '/secret', collect(), 'Action', 'Hidden message', '99', 'ri-car-line', ['image' => 'hidden', 'document' => 'hidden']);
        $richText = app(BlockPresentation::class)->item($item, 'rich-text');
        self::assertSame('', $richText->title);
        self::assertSame('', $richText->message);
        self::assertSame('', $richText->numeric_data);
        self::assertSame('#', $richText->url);
        self::assertSame([], $richText->uploads);
        self::assertSame('<p>Body</p>', $richText->html);
    }

    public function test_legacy_adapter_normalizes_known_settings_without_retaining_executable_metadata(): void
    {
        $result = app(BlockSchema::class)->normalize([[
            'block_type_id' => 1,
            'model_name' => 'Modules\\CMS\\Models\\Post',
            'data_source' => 'model',
            'ratio' => '16:9',
            'items_per_row' => 99,
            'component' => '../../private',
            'has_slides' => 'false',
        ]]);
        self::assertSame('posts', $result[0]['model_name']);
        self::assertSame('16/9', $result[0]['ratio']);
        self::assertSame(4, $result[0]['items_per_row']);
        self::assertFalse($result[0]['has_slides']);
        self::assertArrayNotHasKey('component', $result[0]);
    }

    public function test_future_schema_is_rejected_on_save(): void
    {
        $this->expectException(ValidationException::class);
        app(BlockSchema::class)->normalize([['schema_version' => 2, 'block_type_id' => 1]], true);
    }

    public function test_non_cms_models_are_rejected(): void
    {
        $this->expectException(ValidationException::class);
        app(BlockSchema::class)->normalize([[
            'block_type_id' => 1,
            'data_source' => 'model',
            'model_name' => 'Modules\\IAM\\Models\\CentralUser',
        ]], true);
    }

    #[DataProvider('unsafeEmbeds')]
    public function test_embeds_reject_unapproved_schemes_hosts_and_paths(string $url, string $kind): void
    {
        self::assertNull(app(BlockPresentation::class)->embed($url, $kind));
    }

    public function test_map_reference_uses_an_approved_embed_path(): void
    {
        $url = app(ReferenceFixtures::class)->collections('custom.map')[0]['url'];
        self::assertSame($url, app(BlockPresentation::class)->embed($url, 'map'));
    }
}
