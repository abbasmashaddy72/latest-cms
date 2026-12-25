<?php

declare(strict_types=1);

namespace Modules\Filament\Tests\Feature;

use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Modules\CMS\Filament\Forms\Components\DraftUpload;
use Modules\Filament\Forms\UploadHelp;
use Tests\TestCase;

final class UploadHelpCompatibilityTest extends TestCase
{
    public function test_draft_and_media_uploads_report_the_same_accepted_types_size_and_count(): void
    {
        $messages = [];

        foreach ([FileUpload::class, DraftUpload::class, SpatieMediaLibraryFileUpload::class] as $class) {
            $field = $class::make('attachment')->acceptedFileTypes(['application/pdf'])->maxSize(4096)->multiple()->maxFiles(2);
            self::assertSame(4096, UploadHelp::maximumKiB($field));
            $messages[] = UploadHelp::for($field);
        }
        self::assertSame($messages[0], $messages[1]);
        self::assertSame($messages[0], $messages[2]);
        self::assertStringContainsString('PDF', $messages[0]);
        self::assertStringContainsString('4 MiB', $messages[0]);
        self::assertStringContainsString('2', $messages[0]);
    }
}
