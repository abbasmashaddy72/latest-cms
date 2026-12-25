<?php

declare(strict_types=1);

namespace Modules\CMS\Tests\Unit;

use Illuminate\Validation\ValidationException;
use Modules\CMS\Enums\AspectRatioEnum;
use Modules\CMS\Enums\TextAlignmentTypeEnum;
use Modules\CMS\Services\BlockSchema;
use Tests\TestCase;

class BlockSchemaTest extends TestCase
{
    public function test_enum_block_alignment_and_ratio_are_saved_as_their_values(): void
    {
        $block = app(BlockSchema::class)->normalize([[
            'block_type_id' => 1,
            'alignment' => TextAlignmentTypeEnum::Right,
            'ratio' => AspectRatioEnum::RATIO_21_9,
        ]], true)[0];
        self::assertSame('right', $block['alignment']);
        self::assertSame('21/9', $block['ratio']);
    }

    public function test_old_block_settings_normalize_without_instantiating_a_content_class(): void
    {
        $block = app(BlockSchema::class)->normalize([[
            'block_type_id' => '3',
            'ratio' => '21:9',
            'items_per_row' => 1,
            'has_slides' => 'false',
            'collection_ids' => [2, '2', -1, 'invalid'],
            'legacy_extension' => 'keep',
        ]], true)[0];
        self::assertSame(1, $block['schema_version']);
        self::assertSame('21/9', $block['ratio']);
        self::assertSame([2], $block['collection_ids']);
        self::assertFalse($block['has_slides']);
        self::assertArrayNotHasKey('legacy_extension', $block);
    }

    public function test_unknown_versions_are_skipped_publicly_and_rejected_on_save(): void
    {
        $invalid = [['schema_version' => 2, 'block_type_id' => 1]];
        self::assertSame([], app(BlockSchema::class)->normalize($invalid));
        $this->expectException(ValidationException::class);
        app(BlockSchema::class)->normalize($invalid, true);
    }
}
