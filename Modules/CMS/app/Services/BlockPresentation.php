<?php

declare(strict_types=1);

namespace Modules\CMS\Services;

use Illuminate\Support\Collection;
use Modules\CMS\Support\SafeHtml;
use Modules\CMS\Support\SafeUrl;

class BlockPresentation
{
    public function items(Collection $items, ?string $block = null): Collection
    {
        return $items->map(fn (object $item): object => $this->item($item, $block));
    }

    public function item(object $item, ?string $block = null): object
    {
        $definition = $block ? app(BlockCatalog::class)->definition($block) : null;
        $allowed = fn (string $flag): bool => $definition === null || (bool) ($definition[$flag] ?? false);
        $media = $item->media ?? collect();
        $image = $media->first(fn ($media): bool => in_array($media->collection_name, ['image', 'images'], true) && str_starts_with((string) $media->mime_type, 'image/'));
        $document = $allowed('has_download_button') ? $media->first(fn ($media): bool => $media->mime_type === 'application/pdf') : null;
        $url = $allowed('has_url') ? SafeUrl::resolve((string) ($item->url ?? '')) : '#';
        $uploads = array_intersect_key($item->uploads ?? [], array_filter([
            'image' => $allowed('has_image'),
            'images' => $allowed('has_multiple_images'),
            'document' => $allowed('has_download_button'),
        ]));
        $icon = $allowed('has_icon') && preg_match('/^ri-[a-z0-9-]{1,80}$/D', (string) ($item->icon ?? '')) ? $item->icon : null;

        $title = $allowed('has_title') ? (string) ($item->title ?? '') : '';
        $description = $allowed('has_description') ? (string) ($item->description ?? '') : '';

        return (object) [
            'uploads' => $uploads,
            'id' => $item->getKey(),
            'title' => $title,
            'message' => $allowed('has_message') ? (string) ($item->message ?? '') : '',
            'description' => $description,
            'html' => SafeHtml::clean($description),
            'url' => $url,
            'button_text' => $allowed('has_button_text') ? (string) ($item->button_text ?? '') : '',
            'numeric_data' => $allowed('has_numeric_data') ? (string) ($item->numeric_data ?? '') : '',
            'rating' => $allowed('has_numeric_data') ? max(0, min(5, (int) ($item->numeric_data ?? 0))) : 0,
            'icon' => $icon,
            'image' => $allowed('has_image') ? $image : null,
            'media' => $allowed('has_multiple_images') ? $media->filter(fn ($media): bool => in_array($media->collection_name, ['image', 'images'], true) && str_starts_with((string) $media->mime_type, 'image/')) : collect(),
            'document' => $document,
            'video' => $this->embed($url, 'video'),
            'map' => $this->embed($url, 'map'),
        ];
    }

    public function embed(string $url, string $kind): ?string
    {
        $parts = parse_url($url);

        if (! is_array($parts) || ($parts['scheme'] ?? null) !== 'https' || isset($parts['user']) || isset($parts['port'])) {
            return null;
        }
        $host = strtolower($parts['host'] ?? '');
        $path = $parts['path'] ?? '';

        if ($kind === 'map') {
            if (in_array($host, ['www.google.com', 'maps.google.com'], true)) {
                return $path === '/maps/embed' || str_starts_with($path, '/maps/embed/') ? $url : null;
            }

            return $host === 'www.openstreetmap.org' && $path === '/export/embed.html' ? $url : null;
        }

        if (in_array($host, ['www.youtube.com', 'youtube.com'], true)) {
            parse_str($parts['query'] ?? '', $query);
            $id = $query['v'] ?? (str_starts_with($path, '/embed/') ? substr($path, 7) : '');

            return is_string($id) && preg_match('/^[A-Za-z0-9_-]{11}$/D', $id) ? 'https://www.youtube-nocookie.com/embed/' . $id : null;
        }

        if ($host === 'youtu.be') {
            $id = ltrim($path, '/');

            return preg_match('/^[A-Za-z0-9_-]{11}$/D', $id) ? 'https://www.youtube-nocookie.com/embed/' . $id : null;
        }

        if ($host === 'vimeo.com' && preg_match('/^\/(\d{1,12})$/D', $path, $matches)) {
            return 'https://player.vimeo.com/video/' . $matches[1];
        }

        return null;
    }
}
