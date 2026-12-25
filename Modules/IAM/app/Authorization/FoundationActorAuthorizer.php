<?php

declare(strict_types=1);

namespace Modules\IAM\Authorization;

use Filament\Facades\Filament;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Modules\Base\Contracts\ActorAuthorizer;
use Modules\Base\DTOs\ExecutionContext;
use Modules\IAM\Contracts\ExternalGrantPolicy;
use Modules\Portal\Services\PortalAccess;

class FoundationActorAuthorizer implements ActorAuthorizer
{
    public function allows(string $ability, ExecutionContext $context): bool
    {
        $current = tenancy()->initialized ? (string) tenant()->getTenantKey() : null;

        if ($context->tenantId !== $current || $context->actor->id === null || ! array_key_exists((string) $context->actor->guard, config('auth.guards', []))) {
            return false;
        }
        $actor = Auth::guard($context->actor->guard)->user();

        if (! app(ActorBoundary::class)->allows($actor)) {
            if (! in_array($context->actor->guard, ['customer', 'sub_agent'], true)
                || Filament::getCurrentOrDefaultPanel()?->getAuthGuard() !== $context->actor->guard) {
                return false;
            }
            $actor = app(PortalAccess::class)->actor();
            $allowed = app(ExternalGrantPolicy::class)->permissions($context->actor->guard);

            if (! $actor || ! in_array($ability, $allowed, true)) {
                return false;
            }
        }

        return (string) $actor->getAuthIdentifier() === $context->actor->id && Gate::forUser($actor)->allows($ability);
    }
}
