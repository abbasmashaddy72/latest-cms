<?php

declare(strict_types=1);

namespace Modules\Base\Contracts;

use Illuminate\Database\Eloquent\Model;

interface PublicMediaAccess
{
    public function allows(Model $owner, string $collection, ?string $mime): bool;
}
