<?php

declare(strict_types=1);

namespace Modules\CMS\DTOs;

use Illuminate\Support\Collection;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

readonly class BlockItem
{
    public function __construct(public int|string $id, public string $name, public string $title, public string $description, public string $url, public Collection $media, public string $button_text = 'Read more', public string $message = '', public string $numeric_data = '', public string $icon = '', public array $uploads = []) {}

    public function getFirstMedia(string $collection = 'image'): ?Media
    {
        return $this->media->first(fn (Media $media): bool => $media->collection_name === $collection);
    }

    public function getKey(): int|string
    {
        return $this->id;
    }
}
