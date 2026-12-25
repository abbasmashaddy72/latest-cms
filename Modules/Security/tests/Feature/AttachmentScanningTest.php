<?php

declare(strict_types=1);

namespace Modules\Security\Tests\Feature;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Modules\Security\Contracts\MalwareScanner;
use Modules\Security\Input\ClamAvScanner;
use Modules\Security\Input\UploadGuard;
use Tests\TestCase;

class AttachmentScanningTest extends TestCase
{
    public function test_disabled_scanner_never_reports_an_upload_clean(): void
    {
        config(['security.scanner.enabled' => false]);
        $file = UploadedFile::fake()->createWithContent('contract.pdf', "%PDF-1.4\n%%EOF");
        self::assertFalse(app(ClamAvScanner::class)->clean($file->getRealPath()));
    }

    public function test_emergency_disabled_scanner_accepts_safe_pdf_without_calling_scanner(): void
    {
        config(['security.scanner.enabled' => false]);
        $scanner = new class implements MalwareScanner
        {
            public int $calls = 0;

            public function clean(string $path): bool
            {
                $this->calls++;

                return false;
            }
        };
        $this->app->instance(MalwareScanner::class, $scanner);

        $name = app(UploadGuard::class)->validate(
            UploadedFile::fake()->createWithContent('contract.pdf', "%PDF-1.4\n%%EOF"),
        );

        self::assertMatchesRegularExpression('/^[0-9a-f-]{36}\.pdf$/', $name);
        self::assertSame(0, $scanner->calls);
    }

    public function test_emergency_disabled_scanner_keeps_pdf_content_restrictions(): void
    {
        config(['security.scanner.enabled' => false]);
        Storage::fake('local');

        $this->expectException(ValidationException::class);

        app(UploadGuard::class)->validate(
            UploadedFile::fake()->createWithContent('contract.pdf', "%PDF-1.4\n/JavaScript 2 0 R\n%%EOF"),
        );
    }

    public function test_pdf_action_name_check_distinguishes_case_sensitive_js_from_binary_content(): void
    {
        config(['security.scanner.enabled' => false]);
        Storage::fake('local');

        $guard = app(UploadGuard::class);
        $name = $guard->validate(UploadedFile::fake()->createWithContent('grid.pdf', "%PDF-1.4\nstream\n\x83/js\x93\nendstream\n%%EOF"));
        self::assertStringEndsWith('.pdf', $name);

        $this->expectException(ValidationException::class);
        $guard->validate(UploadedFile::fake()->createWithContent('script.pdf', "%PDF-1.4\n<< /JS (alert) >>\n%%EOF"));
    }

    public function test_pdf_compressed_binary_can_match_a_php_marker_but_trailing_payloads_are_rejected(): void
    {
        config(['security.scanner.enabled' => false]);
        Storage::fake('local');
        $compressed = base64_decode('eJwFwYkBwBAMAMBVrOYLgibeYPreXWhax4MYfPYODZte4qoaTJmcZoii+q2VKHhDztftb8tqwrkPeMtb1H1SEw/y7HWZWYpLZaxEDq0XGD0e3g54kMqZNJK0tY4/d3WEZoe6j9X1B+MIxpKgi4rZlovnqbnbV2KgGb2sXnZXZoltxahZap4maE6dsvDKK/Bot3/faDa0nntZTHXqOdMyFhre9rEaewXP/c4xW1ubl9hUBqj3bMuQPLtDlrzixL6RsZufiKoiDvKZvusJpKz4ZYEw0bO4nQtRX6e9Oe+ezx7jIeS4BoNuVMLzTJiLnlqL+rSZuUr2t7/zMMW1IOztnAU8ULIaqb6+InxdMzY9t2GlFJVa0aT34nwKTDMrlHpkR3A8Pz0juK8MOHbGFesmJ2gd1A7q8rFWTc/OnGJDA0EC6QljGOQ+j3wh2Zg7tIFsK2BS3Wg6OY32QEZye0N2nONJ+LwztKituJZvUCIVE43fWtpMn6sCOTo75iU8IzSVWBIavDa1d+3kEojut7Nkd2/TLgD5VQwbl4sE6jYFWun79lanpwtBDPn7vrivbytr5wU0Cu36dYk/aMoi/A==', strict: true);
        self::assertStringContainsString('<?=', $compressed);
        self::assertStringNotContainsString('<?=', gzuncompress($compressed));
        $pdf = static fn (string $stream): string => "%PDF-1.7\n1 0 obj\n<</Filter/FlateDecode/Length "
            . strlen($stream) . ">>\nstream\n" . $stream . "\nendstream\nendobj\n%%EOF";
        $guard = app(UploadGuard::class);
        $name = $guard->validate(UploadedFile::fake()->createWithContent('valid.pdf', $pdf($compressed)));
        self::assertStringEndsWith('.pdf', $name);
        $nonImage = "%PDF-1.7\n1 0 obj\n<</Type /XObject /Subtype /Image /Width 10 /Height 10"
            . ' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Length ' . strlen($compressed)
            . " /Filter [/FlateDecode /DCTDecode]>>\nstream\n" . $compressed . "\nendstream\nendobj\n%%EOF";

        try {
            $guard->validate(UploadedFile::fake()->createWithContent('invalid-image.pdf', $nonImage));
            self::fail('A non-JPEG stream was accepted as a JPEG image.');
        } catch (ValidationException $exception) {
            self::assertStringContainsString('Executable content', $exception->validator->errors()->first());
        }
        $this->expectException(ValidationException::class);
        $guard->validate(UploadedFile::fake()->createWithContent('unsafe.pdf', $pdf($compressed . '<?= exit;')));
    }

    public function test_emergency_disabled_scanner_keeps_upload_size_restrictions(): void
    {
        config([
            'security.scanner.enabled' => false,
            'security.upload_max_bytes' => 10,
        ]);

        $this->expectException(ValidationException::class);

        app(UploadGuard::class)->validate(
            UploadedFile::fake()->createWithContent('contract.pdf', "%PDF-1.4\nThis PDF exceeds ten bytes.\n%%EOF"),
        );
    }

    public function test_enabling_scanner_after_emergency_bypass_scans_same_file(): void
    {
        $scanner = new class implements MalwareScanner
        {
            public int $calls = 0;

            public function clean(string $path): bool
            {
                $this->calls++;

                return true;
            }
        };
        $this->app->instance(MalwareScanner::class, $scanner);
        $guard = app(UploadGuard::class);
        $file = UploadedFile::fake()->createWithContent('contract.pdf', "%PDF-1.4\n%%EOF");

        config(['security.scanner.enabled' => false]);
        $guard->validate($file);
        self::assertSame(0, $scanner->calls);

        config(['security.scanner.enabled' => true]);
        $guard->validate($file);
        self::assertSame(1, $scanner->calls);
    }

    public function test_rejected_pdf_is_quarantined_even_when_required_extensions_are_misconfigured(): void
    {
        Storage::fake('local');
        config([
            'security.scanner.enabled' => true,
            'security.scanner_required_extensions' => [],
        ]);
        $this->app->instance(MalwareScanner::class, new class implements MalwareScanner
        {
            public function clean(string $path): bool
            {
                return false;
            }
        });

        try {
            app(UploadGuard::class)->validate(UploadedFile::fake()->createWithContent('contract.pdf', "%PDF-1.4\n%%EOF"));
            self::fail('Rejected PDF was accepted.');
        } catch (ValidationException) {
            self::assertCount(1, Storage::disk('local')->allFiles('security/quarantine/central'));
        }
    }

    public function test_clean_content_is_scanned_once_and_changed_content_is_scanned_again(): void
    {
        config(['security.scanner.enabled' => true]);
        $scanner = new class implements MalwareScanner
        {
            public int $calls = 0;

            public function clean(string $path): bool
            {
                $this->calls++;

                return true;
            }
        };
        $this->app->instance(MalwareScanner::class, $scanner);
        $guard = app(UploadGuard::class);
        $file = UploadedFile::fake()->createWithContent('contract.pdf', "%PDF-1.4\n%%EOF");
        self::assertMatchesRegularExpression('/^[0-9a-f-]{36}\.pdf$/', $guard->validate($file));
        $guard->validate($file);
        self::assertSame(1, $scanner->calls);
        file_put_contents($file->getRealPath(), "%PDF-1.4\n2 0 obj\nendobj\n%%EOF");
        $guard->validate($file);
        self::assertSame(2, $scanner->calls);
    }

    public function test_pdf_executable_content_is_rejected_before_a_clean_scanner_can_override_it(): void
    {
        config(['security.scanner.enabled' => true]);
        Storage::fake('local');
        $scanner = new class implements MalwareScanner
        {
            public int $calls = 0;

            public function clean(string $path): bool
            {
                $this->calls++;

                return true;
            }
        };
        $this->app->instance(MalwareScanner::class, $scanner);

        try {
            app(UploadGuard::class)->validate(UploadedFile::fake()->createWithContent('contract.pdf', "%PDF-1.4\n<?PhP exit;\n%%EOF"));
            self::fail('Executable content was accepted.');
        } catch (ValidationException) {
            self::assertSame(0, $scanner->calls);
            self::assertCount(1, Storage::disk('local')->allFiles('security/quarantine/central'));
        }
    }
}
