<?php

declare(strict_types=1);

namespace Modules\Filament\Exports;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Filament\Support\ModelModuleAccess;

class ExportAuthorization
{
    private array $authorizers = [];

    public function contribute(callable $authorizer): void
    {
        $this->authorizers[] = $authorizer;
    }

    public function authorize(Authenticatable $user, string $model): void
    {
        app(ModelModuleAccess::class)->authorize($model);

        foreach ($this->authorizers as $authorizer) {
            $authorizer($user, $model);
        }
    }
}
