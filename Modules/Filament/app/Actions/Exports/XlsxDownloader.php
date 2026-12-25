<?php

declare(strict_types=1);

namespace Modules\Filament\Actions\Exports;

use Filament\Actions\Exports\Downloaders\Contracts\Downloader;
use Filament\Actions\Exports\Models\Export;
use League\Csv\Reader as CsvReader;
use League\Csv\Statement;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;
use Symfony\Component\HttpFoundation\StreamedResponse;

class XlsxDownloader implements Downloader
{
    /**
     * Handle the export download process by checking if the disk is S3 or local.
     */
    public function __invoke(Export $export): StreamedResponse
    {
        abort_unless(config('filesystems.disks.' . $export->file_disk . '.visibility', 'private') !== 'public', 403);
        abort_unless($export->file_name !== '' && basename($export->file_name) === $export->file_name
            && ! str_contains($export->file_name, '\\') && ! preg_match('/[\x00-\x1F\x7F]/', $export->file_name), 403);
        $disk = $export->getFileDisk();
        $directory = $export->getFileDirectory();
        $fileName = $export->file_name . '.xlsx';
        $filePath = $directory . DIRECTORY_SEPARATOR . $fileName;

        // Check if S3 is configured as the storage disk
        if (config('filesystems.disks.' . $export->file_disk . '.driver') === 's3') {
            return $this->handleS3Download($disk, $filePath, $fileName);
        }

        // Use local download if not using S3
        return $this->handleLocalDownload($export, $disk, $directory, $filePath, $fileName);
    }

    /**
     * Generates a temporary URL for S3 download, redirecting the user to it.
     */
    protected function handleS3Download($disk, $filePath, $fileName): StreamedResponse
    {
        if (! $disk->exists($filePath)) {
            abort(404, 'The requested file does not exist.');
        }
        // Generate a temporary S3 URL and redirect the user
        $s3Url = $disk->temporaryUrl($filePath, now()->addMinutes(15));

        return new StreamedResponse(static function (): void {}, 302, [
            'Location' => $s3Url,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Type' => 'text/html',
        ]);
    }

    /**
     * Handles the local download process, converting CSV to XLSX format if needed.
     */
    protected function handleLocalDownload($export, $disk, $directory, $filePath, $fileName): StreamedResponse
    {
        // Direct download if XLSX file already exists
        if ($disk->exists($filePath)) {
            $this->assertConfinedLocalPath($export, $disk, $filePath);

            return $disk->download($filePath);
        }
        // Instantiate XLSX writer and specify CSV delimiter
        $writer = app(Writer::class);
        $csvDelimiter = $export->exporter::getCsvDelimiter();
        // Helper to convert and add CSV rows to the XLSX writer
        $writeRowsFromFile = function (string $file) use ($export, $csvDelimiter, $disk, $writer) {
            $this->assertConfinedLocalPath($export, $disk, $file);
            $csvReader = CsvReader::createFromStream($disk->readStream($file));
            $csvReader->setDelimiter($csvDelimiter);
            $csvResults = Statement::create()->process($csvReader);

            // Write each CSV record as a row in the XLSX file
            foreach ($csvResults->getRecords() as $row) {
                $writer->addRow(Row::fromValues($row));
            }
        };

        // Stream and convert CSV files to XLSX for download
        return response()->streamDownload(
            function () use ($disk, $directory, $fileName, $writer, $writeRowsFromFile) {
                $writer->openToBrowser($fileName);
                // Write header CSV if exists
                $writeRowsFromFile($directory . DIRECTORY_SEPARATOR . 'headers.csv');

                // Write remaining CSV files in the directory
                foreach ($disk->files($directory) as $file) {
                    if (str($file)->endsWith('headers.csv') || ! str($file)->endsWith('.csv')) {
                        continue;
                    }
                    $writeRowsFromFile($file);
                }
                $writer->close();
            },
            $fileName,
            [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ]
        );
    }

    private function assertConfinedLocalPath(Export $export, $disk, string $path): void
    {
        if (config('filesystems.disks.' . $export->file_disk . '.driver') !== 'local') {
            return;
        }
        $root = realpath($disk->path(''));
        $resolved = realpath($disk->path($path));
        abort_unless($root && $resolved && is_file($resolved) && str_starts_with($resolved, rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR), 404);
    }
}
