<?php

declare(strict_types=1);

namespace Modules\Security\Services;

use Illuminate\Database\Eloquent\Builder;
use Modules\Base\Contracts\ActorAuthorizer;
use Modules\Base\Contracts\ContextProvider;
use Modules\Security\Models\SecurityEvent;
use Modules\Base\Contracts\ModuleAccess;

class SecurityAccess
{
    public function allows(string $permission): bool
    {
        return config('security.enabled') === true && app(ModuleAccess::class)->decide('security')->allowed() && app(ActorAuthorizer::class)->allows($permission, app(ContextProvider::class)->current());
    }

    /** @return Builder<SecurityEvent> */
    public function query(string $permission = 'view_security_events'): Builder
    {
        abort_unless($this->allows($permission), 403);
        $tenant = app(ContextProvider::class)->current()->tenantId;

        return SecurityEvent::query()
            ->when($tenant !== null, fn (Builder $query) => $query->where('tenant_key', $tenant), fn (Builder $query) => $this->allows('view_all_security_events') ? $query : $query->whereNull('tenant_key'));
    }

    public function event(int $id, string $permission = 'view_security_events'): SecurityEvent
    {
        return $this->query($permission)->whereKey($id)->firstOrFail();
    }
}
