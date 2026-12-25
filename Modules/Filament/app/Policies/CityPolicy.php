<?php

declare(strict_types=1);

namespace Modules\Filament\Policies;

use Modules\Filament\Central\Resources\CityResource;
use Modules\IAM\Authorization\AbstractShieldResourcePolicy;
use Modules\IAM\Authorization\Concerns\ShieldCrudAbilities;

/** Standard resource permissions follow Shield's configured identifier. */
class CityPolicy extends AbstractShieldResourcePolicy
{
    use ShieldCrudAbilities;

    protected const RESOURCE = CityResource::class;
}
