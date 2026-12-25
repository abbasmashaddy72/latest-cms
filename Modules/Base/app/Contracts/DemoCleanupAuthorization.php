<?php

declare(strict_types=1);

namespace Modules\Base\Contracts;

use Illuminate\Database\Eloquent\Model;

interface DemoCleanupAuthorization
{
    public function allows(Model $record): bool;
}
