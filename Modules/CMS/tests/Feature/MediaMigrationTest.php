<?php

declare(strict_types=1);

namespace Modules\CMS\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MediaMigrationTest extends TestCase
{
    public function test_fresh_media_schema_supports_integer_and_uuid_ownership(): void
    {
        (require module_path('Base', 'database/migrations/2026_10_04_000040_create_media_table.php'))->up();
        DB::table('media')
            ->insert([
                'id' => 1,
                'model_type' => 'ExistingModel',
                'model_id' => 99,
                'collection_name' => 'documents',
                'name' => 'Existing',
                'file_name' => 'existing.pdf',
                'disk' => 'local',
                'size' => 10,
                'manipulations' => '{}',
                'custom_properties' => '{}',
                'generated_conversions' => '{}',
                'responsive_images' => '{}',
            ]);
        $row = DB::table('media')->first();
        self::assertSame('ExistingModel', $row->model_type);
        self::assertSame('99', $row->model_id);
        self::assertSame('existing.pdf', $row->file_name);
        DB::table('media')
            ->insert([
                'id' => 2,
                'model_type' => 'Tenant',
                'model_id' => '963eec26-6930-4b38-8897-8bacb2ea3d41',
                'collection_name' => 'branding',
                'name' => 'Logo',
                'file_name' => 'logo.png',
                'disk' => 'local',
                'size' => 10,
                'manipulations' => '{}',
                'custom_properties' => '{}',
                'generated_conversions' => '{}',
                'responsive_images' => '{}',
            ]);
        self::assertSame('963eec26-6930-4b38-8897-8bacb2ea3d41', DB::table('media')->where('id', 2)->value('model_id'));
    }
}
