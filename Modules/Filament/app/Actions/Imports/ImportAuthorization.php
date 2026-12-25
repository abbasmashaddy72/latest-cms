<?php

declare(strict_types=1);

namespace Modules\Filament\Actions\Imports;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Gate;
use Modules\Filament\Support\ModelModuleAccess;

class ImportAuthorization
{
    private array $authorizers = [];

    public function contribute(callable $authorizer): void
    {
        $this->authorizers[] = $authorizer;
    }

    public function authorize(Authenticatable $user, string $model): void
    {
        app(ModelModuleAccess::class)->authorize($model);

        $handled = false;

        foreach ($this->authorizers as $authorizer) {
            $handled = $authorizer($user, $model) || $handled;
        }

        if (! $handled) {
            Gate::forUser($user)->authorize('create', $model);
        }
    }
}
