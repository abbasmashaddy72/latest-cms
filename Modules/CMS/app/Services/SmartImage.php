<?php

declare(strict_types=1);

namespace Modules\CMS\Services;

use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Modules\Base\Contracts\PublicMediaAccess;
use Modules\Base\Support\PrivateStorage;
use Modules\CMS\Models\Section;
use Modules\CMS\Models\SeoMeta;
use Modules\IAM\Authorization\ActorBoundary;
use Modules\Tenant\Models\Tenant;
use Modules\Tenant\Services\ModuleManager;
use Modules\Tenant\Services\TenantContext;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Throwable;
use UnhandledMatchError;

class SmartImage
{
    public const WIDTHS = [
        320,
        640,
        960,
        1280,
        1600,
    ];

    public const CACHE_SECONDS = 86400;

    public const MAX_VARIANTS_PER_MEDIA = 30;

    private const MAX_BYTES = 20 * 1024 * 1024;

    private array $inspections = [];

    private int $inspectionBytes = 0;

    public function authorize(Media $media): void
    {
        if ($media->model instanceof Tenant && tenancy()->initialized) {
            abort_unless((string) $media->model->getTenantKey() === (string) tenant('id'), 404);
        }
        abort_unless(config('cms.enabled') && app(ModuleManager::class)->isAvailable('cms') && $media->model, 404);
        $public = ! $media->getCustomProperty('private', false) && app(PublicMediaAccess::class)->allows($media->model, $media->collection_name, $media->mime_type);
        $actor = auth(tenancy()->initialized ? 'tenant' : 'web')->user();
        $owner = match (true) {
            $media->model instanceof Section => $media->model->sectionable, $media->model instanceof SeoMeta => $media->model->seoable, default => $media->model
        };
        $preview = $owner && app(ActorBoundary::class)->allows($actor, $owner)
            && Gate::forUser($actor)->allows('view', $owner) && Gate::forUser($actor)->allows('update', $owner);
        abort_unless($public || $preview, 404);
    }

    /** @return array{string, int, int, string} */
    public function inspect(Media $media): array
    {
        $this->authorize($media);
        $key = $this->context() . ':' . $media->uuid . ':' . $media->updated_at . ':' . $media->file_name;

        if (isset($this->inspections[$key])) {
            return $this->inspections[$key];
        }
        $bytes = $this->bytes($media);

        try {
            $info = getimagesizefromstring($bytes);
        } catch (Throwable) {
            $info = false;
        }
        abort_unless($info && in_array($info['mime'], ['image/jpeg', 'image/png', 'image/webp', 'image/avif'], true)
            && $info[0] > 0 && $info[1] > 0 && $info[0] * $info[1] <= 25_000_000, 422);
        $value = [$bytes, (int) $info[0], (int) $info[1], $info['mime']];

        if ($this->inspectionBytes + strlen($bytes) <= 8 * 1024 * 1024) {
            $this->inspectionBytes += strlen($bytes);
            $this->inspections[$key] = $value;
        }

        return $value;
    }

    public function attributes(Media $media, string $template = 'content'): array
    {
        [, $width, $height, $mime] = $this->inspect($media);
        $preset = $this->preset($template);
        $widths = array_values(array_filter(self::WIDTHS, fn (int $candidate): bool => $candidate <= min($width, $preset['max_width'])));

        if (! $widths) {
            $widths = [320];
        }
        $formats = $this->formats($mime);
        $fallback = end($formats);
        $set = function (string $format) use ($media, $template, $widths, $width): string {
            return implode(', ', array_map(fn (int $requested): string => $this->url($media, $requested, $template, $format) . ' ' . min($width, $requested) . 'w', $widths));
        };
        $sources = [];

        foreach (array_diff($formats, [$fallback]) as $format) {
            $sources[] = ['type' => $this->mime($format), 'srcset' => $set($format)];
        }
        $ratio = $preset['ratio'];

        return [
            'src' => $this->url($media, $widths[min(1, count($widths) - 1)], $template, $fallback),
            'srcset' => $set($fallback),
            'sources' => $sources,
            'width' => min($width, $preset['max_width']),
            'height' => $ratio ? max(1, (int) round(min($width, $preset['max_width']) / $ratio)) : max(1, (int) round($height * min(1, $preset['max_width'] / $width))),
        ];
    }

    public function url(Media $media, int $width = 1280, string $template = 'content', string $format = 'webp'): string
    {
        $parameters = [
            'media' => $media->getKey(),
            'template' => $template,
            'width' => $width,
            'format' => $format,
        ];

        if ($media->model instanceof Tenant && tenancy()->initialized) {
            return URL::signedRoute('cms.media.rendition', [
                ...$parameters,
                'source' => 'branding',
                'context' => (string) tenant('id'),
                'uuid' => $media->uuid,
            ]);
        }

        return route('cms.media.rendition', $parameters);
    }

    public function variant(Media $media, int $width, string $template = 'content', string $format = 'webp'): string
    {
        abort_unless(in_array($width, self::WIDTHS, true), 422);
        $preset = $this->preset($template);
        $this->authorize($media);
        [$bytes, $sourceWidth, $sourceHeight, $mime] = $this->inspect($media);
        abort_unless(in_array($format, $this->formats($mime), true), 422);
        $directory = 'cms-variants/' . hash('sha256', $this->context()) . '/' . hash('sha256', (string) $media->uuid);
        $key = $directory . '/' . hash('sha256', json_encode([
            $media->disk,
            $media->getPathRelativeToRoot(),
            hash('sha256', $bytes),
            $width,
            $template,
            $preset,
            $format,
            2,
        ], JSON_THROW_ON_ERROR)) . '.' . $format;
        $cache = Storage::disk(PrivateStorage::disk());
        $seconds = max(60, min(604800, (int) self::CACHE_SECONDS));

        /** @var LockProvider $lockStore */
        $lockStore = Cache::store()->getStore();

        return $lockStore->lock('cms-image:' . hash('sha256', $directory), 30)->block(
            5,
            function () use ($cache, $key, $directory, $seconds, $bytes, $sourceWidth, $sourceHeight, $width, $preset, $format): string {
                if ($cache->exists($key) && $cache->lastModified($key) >= time() - $seconds && $cache->size($key) <= self::MAX_BYTES) {
                    return $cache->get($key);
                }
                $result = $this->encode($bytes, $sourceWidth, $sourceHeight, $width, $preset, $format);
                abort_unless($result !== '' && strlen($result) <= self::MAX_BYTES && $cache->put($key, $result, ['visibility' => 'private']), 503);
                $files = $cache->files($directory);
                $limit = max(5, min(100, (int) self::MAX_VARIANTS_PER_MEDIA));

                if (count($files) > $limit) {
                    usort($files, fn (string $a, string $b): int => $cache->lastModified($a) <=> $cache->lastModified($b));
                    $cache->delete(array_slice(array_values(array_diff($files, [$key])), 0, count($files) - $limit));
                }

                return $result;
            }
        );
    }

    public function bytes(Media $media): string
    {
        $this->authorize($media);

        if ($media->model instanceof Tenant && tenancy()->initialized) {
            return app(TenantContext::class)->central(fn (): string => $this->readBytes($media));
        }

        return $this->readBytes($media);
    }

    public function mime(string $format): string
    {
        return match ($format) {
            'avif' => 'image/avif', 'webp' => 'image/webp', 'png' => 'image/png', 'jpg' => 'image/jpeg', default => abort(422)
        };
    }

    public function preset(string $template): array
    {
        $presets = [
            'content' => ['max_width' => 1600, 'ratio' => null],
            'hero' => ['max_width' => 1600, 'ratio' => 16 / 9],
            'card' => ['max_width' => 960, 'ratio' => 4 / 3],
            'square' => ['max_width' => 640, 'ratio' => 1],
            'background' => ['max_width' => 1600, 'ratio' => null],
        ];
        abort_unless(isset($presets[$template]), 422);

        return $presets[$template];
    }

    public function formats(string $mime): array
    {
        $formats = [];

        if (function_exists('imagewebp') && (imagetypes() & IMG_WEBP)) {
            $formats[] = 'webp';
        }
        $formats[] = $mime === 'image/png' ? 'png' : 'jpg';

        return $formats;
    }

    private function encode(string $bytes, int $sourceWidth, int $sourceHeight, int $width, array $preset, string $format): string
    {
        $targetWidth = min($width, $sourceWidth, $preset['max_width']);
        $targetHeight = $preset['ratio'] ? max(1, (int) round($targetWidth / $preset['ratio'])) : max(1, (int) round($sourceHeight * $targetWidth / $sourceWidth));
        abort_unless(function_exists('imagecreatefromstring'), 503, 'The image codec is unavailable.');

        try {
            $source = imagecreatefromstring($bytes);
        } catch (Throwable) {
            $source = false;
        }
        abort_unless($source !== false, 422);
        $target = imagecreatetruecolor($targetWidth, $targetHeight);
        abort_unless($target !== false, 503);
        imagealphablending($target, false);
        imagesavealpha($target, true);
        imagefill($target, 0, 0, imagecolorallocatealpha($target, 255, 255, 255, $format === 'jpg' ? 0 : 127));
        $cropWidth = $sourceWidth;
        $cropHeight = $sourceHeight;

        if ($preset['ratio']) {
            if ($sourceWidth / $sourceHeight > $preset['ratio']) {
                $cropWidth = max(1, (int) round($sourceHeight * $preset['ratio']));
            } else {
                $cropHeight = max(1, (int) round($sourceWidth / $preset['ratio']));
            }
        }
        imagecopyresampled(
            $target,
            $source,
            0,
            0,
            (int) (($sourceWidth - $cropWidth) / 2),
            (int) (($sourceHeight - $cropHeight) / 2),
            $targetWidth,
            $targetHeight,
            $cropWidth,
            $cropHeight
        );
        ob_start();

        try {
            $success = match ($format) {
                'avif' => imageavif($target, null, 65), 'webp' => imagewebp($target, null, 82),
                'png' => imagepng($target, null, 6), 'jpg' => imagejpeg($target, null, 85),
                default => throw new UnhandledMatchError,
            };
            abort_unless($success, 503);

            return (string) ob_get_contents();
        } finally {
            ob_end_clean();
            imagedestroy($source);
            imagedestroy($target);
        }
    }

    private function readBytes(Media $media): string
    {
        $path = $media->getPathRelativeToRoot();
        abort_unless(! str_contains($path, '..') && ! str_contains($path, '\\') && ! str_starts_with($path, '/') && ! str_contains($path, '://'), 404);
        $disk = Storage::disk($media->disk);
        abort_unless($disk->exists($path) && $disk->size($path) > 0 && $disk->size($path) <= self::MAX_BYTES, 404);
        $stream = $disk->readStream($path);
        abort_unless(is_resource($stream), 404);

        try {
            $bytes = stream_get_contents($stream, self::MAX_BYTES + 1);
        } finally {
            fclose($stream);
        }
        abort_unless(is_string($bytes) && strlen($bytes) <= self::MAX_BYTES, 422);

        return $bytes;
    }

    private function context(): string
    {
        return tenancy()->initialized ? (string) tenant('id') : 'central';
    }
}
