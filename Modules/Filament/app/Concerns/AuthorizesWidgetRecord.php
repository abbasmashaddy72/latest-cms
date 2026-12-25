<?php

declare(strict_types=1);

namespace Modules\Filament\Concerns;

use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;

trait AuthorizesWidgetRecord
{
    public function mountAuthorizesWidgetRecord(): void
    {
        $this->authorizeWidgetRecord();
    }

    public function hydrateAuthorizesWidgetRecord(): void
    {
        $this->authorizeWidgetRecord();
    }

    private function authorizeWidgetRecord(): void
    {
        abort_unless($this->record instanceof Model && Filament::auth()->check(), 403);
        Gate::forUser(Filament::auth()->user())->authorize('view', $this->record);
    }
}
