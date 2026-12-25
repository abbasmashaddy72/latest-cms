<?php

declare(strict_types=1);

namespace Modules\CMS\Http\Controllers;

use Modules\CMS\Services\SmartImage;
use Modules\Tenant\Models\Tenant;
use Modules\Tenant\Services\TenantContext;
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
            abort_unless(tenancy()->initialized && request()->hasValidSignature() && (string) request()->query('context') === (string) tenant('id'), 404);
            $tenantId = (string) tenant('id');
            $media = app(TenantContext::class)->central(function () use ($class, $id): Media {
                $record = $class::findOrFail($id);
                $record->setConnection(config('tenancy.database.central_connection'));
                $record->load('model');

                return $record;
            });
            abort_unless($media->model instanceof Tenant && (string) $media->model->getTenantKey() === $tenantId
                && hash_equals((string) $media->uuid, (string) request()->query('uuid')), 404);

            return $media;
        }
        abort_unless(request()->query('source') === null, 404);

        return $class::findOrFail($id);
    }
}
