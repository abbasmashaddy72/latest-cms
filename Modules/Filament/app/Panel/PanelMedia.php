<?php

declare(strict_types=1);

namespace Modules\Filament\Panel;

use Filament\Panel;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Throwable;

class PanelMedia
{
    public function configure(Panel $panel, ?Model $owner, float $height, ?float $width = null, string $sizing = 'height'): void
    {
        $height = max(1, min(8, $height));
        $width = $width === null ? null : max(2, min(24, $width));
        $sizing = in_array($sizing, ['height', 'width', 'contain'], true) ? $sizing : 'height';

        $panel->favicon(asset('favicon.png'))
            ->brandLogo(null)
            ->darkModeBrandLogo(null)
            ->brandLogoHeight($sizing === 'width' ? 'auto' : $height . 'rem');

        if ($owner === null || ! method_exists($owner, 'getMedia')) {
            return;
        }

        try {
            $media = $owner->getMedia('*')->whereIn('collection_name', ['favicon', 'light_logo', 'dark_logo'])->keyBy('collection_name');
        } catch (Throwable) {
            return;
        }
        $logo = fn (?Model $image): Htmlable|string|null => ($url = $this->url($image)) && $width !== null
            ? view('filament-infrastructure::filament.brand-logo', [
                'url' => $url,
                'height' => $height,
                'width' => $width,
                'sizing' => $sizing,
            ])
            : $url;

        $panel->favicon($this->url($media->get('favicon')) ?? asset('favicon.png'))
            ->brandLogo($logo($media->get('light_logo')))
            ->darkModeBrandLogo($logo($media->get('dark_logo')));
    }

    /**
     * @param Media|null $media
     */
    private function url(?Model $media): ?string
    {
        if ($media === null) {
            return null;
        }

        try {
            $disk = $media->disk ?? config('filesystems.default');
            if (! Storage::disk($disk)->exists($media->getPathRelativeToRoot())) {
                return null;
            }

            return $disk === 'local'
                ? $media->getTemporaryUrl(now()->addHours(2))
                : $media->getFullUrl();
        } catch (Throwable) {
            return null;
        }
    }
}
