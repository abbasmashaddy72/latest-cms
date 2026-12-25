<?php

declare(strict_types=1);

namespace Modules\CMS\Http\Controllers;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Modules\Base\Support\PrivateStorage;
use Modules\CMS\Services\DraftMedia;
use Modules\IAM\Authorization\ActorBoundary;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class AssetController
{
    public function show(string $asset): Response
    {
        $media = app(DraftMedia::class);
        abort_unless(request()->hasValidSignature() && request()->query('context') === $media->context(), 404);

        if (request()->filled('actor')) {
            $actor = auth(tenancy()->initialized ? 'tenant' : 'web')->user();
            abort_unless(app(ActorBoundary::class)->allows($actor) && (string) $actor->getAuthIdentifier() === (string) request()->query('actor'), 404);
        }

        try {
            $path = $media->path(Crypt::decryptString(strtr($asset, '-_', '+/')));
        } catch (Throwable) {
            abort(404);
        }
        abort_unless($path && Storage::disk(PrivateStorage::disk())->exists($path), 404);
        $disk = Storage::disk(PrivateStorage::disk());
        abort_if($disk->size($path) > 10485760, 404);
        $mime = $disk->mimeType($path);
        abort_unless(in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'], true), 404);
        $headers = [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ];

        if ($mime === 'application/pdf') {
            $headers['Content-Disposition'] = 'attachment; filename="document.pdf"';
        }

        return response($disk->get($path), 200, $headers);
    }
}
