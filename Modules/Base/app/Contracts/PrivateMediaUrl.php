<?php

declare(strict_types=1);

namespace Modules\Base\Contracts;

use DateTimeInterface;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

interface PrivateMediaUrl
{
    public function privateMediaUrl(Media $media, DateTimeInterface $expiration): string;
}
