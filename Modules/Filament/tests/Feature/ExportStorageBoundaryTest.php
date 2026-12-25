<?php

declare(strict_types=1);

namespace Modules\Filament\Tests\Feature;

use Filament\Actions\Exports\Models\Export;
use Illuminate\Support\Facades\Storage;
use Modules\Base\Tests\Concerns\CommercialFixtures;
use Modules\Filament\Actions\Exports\XlsxDownloader;
use Modules\IAM\Models\CentralUser;
use Modules\InMotor\Filament\Exports\MotorPolicyExporter;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\TestRecordSeeder;
use Tests\TestCase;

class ExportStorageBoundaryTest extends TestCase
{
    use CommercialFixtures;

    public function test_actual_export_disk_selects_private_s3_redirect_without_exiting_the_request(): void
    {
        $disk = Storage::fake('private-remote');
        config([
            'filesystems.disks.private-remote.driver' => 's3',
            'filesystems.disks.private-remote.visibility' => 'private',
            'filament.default_filesystem_disk' => 'local',
        ]);
        $disk->buildTemporaryUrlsUsing(fn (): string => 'https://storage.example.test/private.xlsx?synthetic-signature');
        $export = $this->export('private-remote');
        $disk->put($export->getFileDirectory() . '/private.xlsx', 'synthetic-xlsx');
        $response = app(XlsxDownloader::class)($export);
        self::assertSame(302, $response->getStatusCode());
        self::assertSame('https://storage.example.test/private.xlsx?synthetic-signature', $response->headers->get('Location'));
        ob_start();
        $response->sendContent();
        self::assertSame('', ob_get_clean());
        self::assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }

    public function test_public_export_disk_is_rejected_before_reading_private_data(): void
    {
        Storage::fake('public');
        config(['filesystems.disks.public.visibility' => 'public']);
        $this->expectException(HttpException::class);
        app(XlsxDownloader::class)($this->export('public'));
    }

    public function test_untrusted_filename_cannot_read_another_export_directory(): void
    {
        Storage::fake('local');
        $export = $this->export('local');
        $export->file_name = '../another/private';
        $this->expectException(HttpException::class);
        app(XlsxDownloader::class)($export);
    }

    private function export(string $disk): Export
    {
        $actor = TestRecordSeeder::create(CentralUser::class, []);

        return Export::create([
            'file_disk' => $disk,
            'file_name' => 'private',
            'exporter' => MotorPolicyExporter::class,
            'total_rows' => 1,
            'user_type' => $actor::class,
            'user_id' => $actor->id,
        ]);
    }
}
