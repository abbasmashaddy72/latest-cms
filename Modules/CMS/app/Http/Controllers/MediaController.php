<?php

declare(strict_types=1);

namespace Modules\CMS\Http\Controllers;

use Modules\Base\Models\SettingAsset;
use Modules\CMS\Services\SmartImage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Symfony\Component\HttpFoundation\Response;

class MediaController
{
    public function image(string $media, int $width, SmartImage $images): Response
    {
        $record = $this->record($media);

        return response($images->variant($record, $width), 200, [
            'Content-Type' => 'image/webp',
            'Cache-Control' => 'private, max-age=0, must-revalidate',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function rendition(string $media, string $template, int $width, string $format, SmartImage $images): Response
    {
        $record = $this->record($media);

        return response($images->variant($record, $width, $template, $format), 200, [
            'Content-Type' => $images->mime($format),
            'Cache-Control' => 'private, max-age=0, must-revalidate',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function download(string $media, SmartImage $images): Response
    {
        $record = $this->record($media);
        $images->authorize($record);
        abort_unless($record->mime_type === 'application/pdf', 404);

        $bytes = $images->bytes($record);
        abort_unless(str_starts_with($bytes, '%PDF-') && ! preg_match('~/JavaScript|/JS\b|/Launch|/EmbeddedFile~i', $bytes), 422);

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="document.pdf"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function record(string $id): Media
    {
        $class = config('media-library.media_model');

        if (request()->query('source') === 'branding') {
            $record = $class::findOrFail($id);
            $record->load('model');
            abort_unless($record->model instanceof SettingAsset
                && hash_equals((string) $record->uuid, (string) request()->query('uuid')), 404);

            return $record;
        }
        abort_unless(request()->query('source') === null, 404);

        return $class::findOrFail($id);
    }
}
