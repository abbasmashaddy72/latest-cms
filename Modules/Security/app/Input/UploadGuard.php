<?php

declare(strict_types=1);

namespace Modules\Security\Input;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Base\Contracts\ContextProvider;
use Modules\Base\Diagnostics\ModuleLog;
use Modules\Base\Support\PrivateStorage;
use Modules\Security\Contracts\MalwareScanner;
use Modules\Security\Contracts\UploadValidator;
use Throwable;

class UploadGuard implements UploadValidator
{
    private const TYPES = [
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
        'webp' => ['image/webp'],
        'pdf' => ['application/pdf'],
        'csv' => ['text/plain', 'text/csv'],
        'txt' => ['text/plain'],
        'xlsx' => [
            'application/zip',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ],
        'xlsm' => [
            'application/zip',
            'application/vnd.ms-excel.sheet.macroenabled.12',
            'application/vnd.ms-excel.sheet.macroEnabled.12',
        ],
        'xls' => [
            'application/vnd.ms-excel',
            'application/x-ole-storage',
        ],
        'zip' => ['application/zip'],
    ];

    private array $approved = [];

    public function validate(UploadedFile $file, bool $public = false): string
    {
        $name = rawurldecode($file->getClientOriginalName());
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));

        $allowedPublicExtensions = ['jpg', 'jpeg', 'png', 'webp'];
        $maxBytes = (int) config('security.upload_max_bytes', 10485760);

        if (
            ! $file->isValid()
            || $file->getSize() <= 0
            || $file->getSize() > $maxBytes
            || ! preg_match('/^[a-zA-Z0-9][a-zA-Z0-9._ ()-]{0,119}$/D', $name)
            || preg_match('/\.(php\d*|phtml|phar|html?|svg|js|exe|sh)(\.|$)/i', $name)
            || ! isset(self::TYPES[$extension])
            || ! in_array($file->getMimeType(), self::TYPES[$extension], true)
            || ($public && ! in_array($extension, $allowedPublicExtensions, true))
        ) {
            ModuleLog::write('security', 'security', 'upload.validation_failed', 'warning', [
                'operation' => 'upload_metadata',
                'failure_code' => 'filename_type_size_invalid',
            ]);

            throw ValidationException::withMessages(['files' => 'The filename, type, size or visibility is unsafe.']);
        }

        $path = $file->getRealPath();

        if (
            ! is_string($path)
            || $path === ''
            || ! is_file($path)
            || ! is_readable($path)
        ) {
            throw ValidationException::withMessages(['files' => 'The uploaded file is missing or cannot be read safely. Please upload it again.']);
        }

        try {
            $content = @file_get_contents($path);
        } catch (Throwable) {
            $content = false;
        }

        if ($content === false) {
            throw ValidationException::withMessages(['files' => 'The uploaded file cannot be read safely. Please upload it again.']);
        }

        if (
            $this->containsPhp($content, $extension === 'pdf')
            || (
                $extension === 'pdf'
                && (preg_match('~/JavaScript|/Launch|/EmbeddedFile~i', $content) || preg_match('~/JS\b~', $content))
            )
        ) {
            ModuleLog::write('security', 'security', 'upload.validation_failed', 'warning', [
                'operation' => 'upload_content_scan',
                'failure_code' => 'executable_content_detected',
            ]);
            $this->quarantine($file);

            throw ValidationException::withMessages(['files' => 'Executable content was detected. The upload was rejected.']);
        }

        if (in_array($extension, $allowedPublicExtensions, true)) {
            try {
                $dimensions = @getimagesize($path);
            } catch (Throwable) {
                $dimensions = false;
            }

            $maxPixels = min(
                25000000,
                (int) config('security.image_max_pixels', 25000000),
            );

            if (
                $dimensions === false
                || $dimensions[0] < 1
                || $dimensions[1] < 1
                || $maxPixels < $dimensions[0] * $dimensions[1]
            ) {
                throw ValidationException::withMessages(['files' => 'Invalid or oversized image content.']);
            }
        }

        $identity = hash('sha256', $content);

        $scannerExtensions = array_unique([
            ...config('security.scanner_required_extensions', [
                'pdf',
                'xlsx',
                'zip',
            ]),
            'pdf',
            'xls',
            'xlsx',
            'zip',
        ]);

        $scanRequired = in_array($extension, $scannerExtensions, true);

        if ($scanRequired && ! config('security.scanner.enabled', true)) {
            // Explicit emergency bypass. Metadata/content validation above stays mandatory.
            // Do not mark the hash as scanned: a later enabled scan must run normally.
            ModuleLog::required('security', 'security', 'scanner.bypassed', 'warning', [
                'operation' => 'upload_security_guard',
                'failure_code' => 'scanner_disabled_by_configuration',
            ]);
        } elseif ($scanRequired && ! isset($this->approved[$identity])) {
            try {
                $clean = app()->bound(MalwareScanner::class)
                    && app(MalwareScanner::class)->clean($path);
            } catch (Throwable) {
                $clean = false;
            }

            if (! $clean) {
                $this->quarantine($file);

                throw ValidationException::withMessages(['files' => 'The required malware scanner rejected this upload or is unavailable.']);
            }

            if (count($this->approved) < 128) {
                $this->approved[$identity] = true;
            }
        }

        return (string) Str::uuid() . '.' . $extension;
    }

    private function containsPhp(string $content, bool $pdf): bool
    {
        $pattern = '/<\?(?:php|=)/i';
        if (! preg_match_all($pattern, $content, $markers, PREG_OFFSET_CAPTURE)) {
            return false;
        }

        if (! $pdf || ! preg_match_all(
            '~(?:\A|[\r\n])\d+\s+\d+\s+obj\s*<<\s*(?:/Filter\s*/FlateDecode\s*/Length\s+(?<plainLength>\d{1,8})'
            . '|/Type\s*/XObject\s*/Subtype\s*/Image\s*/Width\s+(?<width>\d{1,5})\s*/Height\s+(?<height>\d{1,5})'
            . '\s*/ColorSpace\s*/Device(?:RGB|Gray)\s*/BitsPerComponent\s+8\s*/Length\s+(?<imageLength>\d{1,8})'
            . '\s*/Filter\s*\[\s*/FlateDecode\s*/DCTDecode\s*\])\s*>>\s*stream(?:\r\n|\n)~',
            $content,
            $streams,
            PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL,
        )) {
            return true;
        }

        // Only exempt markers inside a complete, bounded Flate stream with a direct length.
        $remaining = array_column($markers[0], 1);
        $decodeBudget = 4 * 1024 * 1024;
        foreach ($streams as $stream) {
            [$header, $offset] = $stream[0];
            $length = (int) ($stream['imageLength'][0] ?? $stream['plainLength'][0]);
            $start = $offset + strlen($header);
            $end = $start + $length;
            $inside = array_filter($remaining, static fn (int $marker): bool => $marker >= $start && $marker + 3 <= $end);
            if ($inside === [] || ! preg_match('/\G(?:\r\n|\r|\n)?endstream\s+endobj\b/', $content, offset: $end)) {
                continue;
            }

            if ($decodeBudget <= 0) {
                return true;
            }
            $compressed = substr($content, $start, $length);
            $decoded = @gzuncompress($compressed, $decodeBudget);
            if ($decoded === false || preg_match('~<\?(?:php|=)|/(?:JavaScript|JS|Launch|EmbeddedFile)\b~i', $decoded)) {
                return true;
            }
            if ($stream['imageLength'][0] !== null) {
                $size = @getimagesizefromstring($decoded);
                if ($size === false || $size[2] !== IMAGETYPE_JPEG || ! str_ends_with($decoded, "\xFF\xD9")
                    || $size[0] !== (int) $stream['width'][0] || $size[1] !== (int) $stream['height'][0]
                    || $size[0] * $size[1] > 25_000_000) {
                    return true;
                }
            }
            $inflater = inflate_init(ZLIB_ENCODING_DEFLATE);
            if ($inflater === false || @inflate_add($inflater, $compressed, ZLIB_FINISH) === false
                || inflate_get_status($inflater) !== ZLIB_STREAM_END || inflate_get_read_len($inflater) !== $length) {
                return true;
            }
            $decodeBudget -= strlen($decoded);
            $remaining = array_diff_key($remaining, $inside);
        }

        return $remaining !== [];
    }

    private function quarantine(UploadedFile $file): void
    {
        try {
            $scope = (string) (
                app(ContextProvider::class)->current()->tenantId ?? 'central'
            );

            if (! preg_match('/^[a-zA-Z0-9_-]{1,191}$/D', $scope)) {
                $scope = hash('sha256', $scope);
            }

            $path = $file->getRealPath();

            if (
                ! is_string($path)
                || $path === ''
                || ! is_file($path)
                || ! is_readable($path)
            ) {
                ModuleLog::write('security', 'security', 'upload_quarantine_skipped_source_file_unavailable', 'warning', []);

                return;
            }

            $diskName = config('filesystems.default');

            if (! PrivateStorage::allows($diskName)) {
                ModuleLog::required('security', 'security', 'quarantine_storage_failed', 'error', ['reason' => 'private_disk_not_configured']);

                return;
            }

            $stored = Storage::disk($diskName)->putFileAs(
                'security/quarantine/' . $scope,
                $file,
                (string) Str::uuid() . '.quarantine',
                ['visibility' => 'private'],
            );

            if ($stored === false) {
                ModuleLog::required('security', 'security', 'quarantine_storage_failed', 'error', []);
            }
        } catch (Throwable $exception) {
            ModuleLog::required('security', 'security', 'quarantine_failed', 'error', ['exception_class' => $exception::class]);
        }
    }
}
