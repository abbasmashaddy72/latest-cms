<?php

declare(strict_types=1);

namespace Modules\Security\Policies;

use Modules\IAM\Authorization\AbstractShieldResourcePolicy;
use Modules\IAM\Authorization\Concerns\ShieldCrudAbilities;
use Modules\Security\Filament\Central\Resources\BlacklistedIpResource;

/** Central/Filament policy; permission names exactly match the Shield generator. */
class BlacklistedIpPolicy extends AbstractShieldResourcePolicy
{
    use ShieldCrudAbilities;

    protected const RESOURCE = BlacklistedIpResource::class;
}
