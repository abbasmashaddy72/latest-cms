<?php

declare(strict_types=1);

namespace Modules\Base\Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Modules\Base\Geography\GeographySchema;
use Modules\Base\Models\Country;
use RuntimeException;
use Tests\Support\TestRecordSeeder;
use Tests\TestCase;

class GeographyConnectionTest extends TestCase
{
    public function test_lfs_pointer_and_corrupt_release_files_fail_before_opening_sqlite(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'geography-');

        try {
            foreach ([
                "version https://git-lfs.github.com/spec/v1\noid sha256:abc\n" => 'Git LFS pointer',
                'not a database' => 'not a SQLite database',
            ] as $content => $message) {
                file_put_contents($path, $content);

                try {
                    GeographySchema::validateFile($path);
                    self::fail('Invalid release artifact was accepted.');
                } catch (RuntimeException $exception) {
                    self::assertStringContainsString($message, $exception->getMessage());
                }
                self::assertSame($content, file_get_contents($path));
            }
        } finally {
            unlink($path);
        }
    }

    public function test_shared_sqlite_lookup_is_separate_and_validation_is_idempotent(): void
    {
        config(['activitylog.enabled' => false]);
        $country = TestRecordSeeder::create(Country::class, ['id' => 101]);
        self::assertSame('geography_fixture', $country->getConnectionName());
        self::assertSame(0, Artisan::call('base:geography:init'));
        self::assertSame(0, Artisan::call('base:geography:init', ['--seed' => true]));
        self::assertFalse(Schema::connection('sqlite')->hasTable('countries'));
        self::assertSame(101, Country::sole()->id);
    }
}
