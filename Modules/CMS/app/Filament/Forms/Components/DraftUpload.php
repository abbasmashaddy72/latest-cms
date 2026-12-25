<?php

declare(strict_types=1);

namespace Modules\CMS\Filament\Forms\Components;

use Filament\Forms\Components\FileUpload;
use Illuminate\Support\Facades\Storage;
use Modules\Base\Support\PrivateStorage;
use Modules\CMS\Services\DraftMedia;

/** Uploads are staged by ContentDrafts; this field cannot mutate live media relations. */
class DraftUpload extends FileUpload
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->disk(fn () => PrivateStorage::disk())
            ->visibility('private')
            ->storeFiles(false)
            ->maxSize(10240);
        $this->getUploadedFileUsing(function (string $file): ?array {
            $path = app(DraftMedia::class)->path($file);
            $disk = Storage::disk(PrivateStorage::disk());

            if ($path === null || ! $disk->exists($path)) {
                return null;
            }

            return [
                'name' => basename($path),
                'size' => $disk->size($path),
                'type' => $disk->mimeType($path),
                'url' => app(DraftMedia::class)->url($path, true),
            ];
        });
    }
}
