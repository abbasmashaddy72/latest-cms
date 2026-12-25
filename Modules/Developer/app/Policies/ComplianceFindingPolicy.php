<?php

declare(strict_types=1);

namespace Modules\Developer\Policies;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Developer\Models\ComplianceFinding;
use Modules\Developer\Services\DeveloperAccess;
use Modules\IAM\Authorization\AbstractShieldResourcePolicy;

/** Central-only policy, including queued Filament exports' per-record reauthorization. */
class ComplianceFindingPolicy extends AbstractShieldResourcePolicy
{
    public function viewAny(Authenticatable $user): bool
    {
        return app(DeveloperAccess::class)->allows('view_architecture_compliance', $user);
    }

    public function view(Authenticatable $user, ComplianceFinding $record): bool
    {
        return app(DeveloperAccess::class)->allows('view_architecture_compliance', $user);
    }
}
