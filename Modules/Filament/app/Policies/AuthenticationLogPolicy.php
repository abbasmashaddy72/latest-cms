<?php

declare(strict_types=1);

namespace Modules\Filament\Policies;

use Modules\IAM\Authorization\AbstractShieldResourcePolicy;
use Modules\IAM\Authorization\Concerns\ShieldCrudAbilities;
use Tapp\FilamentAuthenticationLog\Resources\AuthenticationLogResource;

class AuthenticationLogPolicy extends AbstractShieldResourcePolicy
{
    use ShieldCrudAbilities;

    protected const RESOURCE = AuthenticationLogResource::class;
}
