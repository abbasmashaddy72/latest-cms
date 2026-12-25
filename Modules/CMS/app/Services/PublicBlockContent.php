<?php

declare(strict_types=1);

namespace Modules\CMS\Services;

use Illuminate\Support\Collection;

class PublicBlockContent
{
    public function items(string $key, array $options = []): Collection
    {
        return app(DataSources::class)->records($key, $options);
    }
}
