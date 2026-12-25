<?php

declare(strict_types=1);

namespace Modules\CMS\Policies;

use Modules\CMS\Filament\Resources\CollectionResource;
use Modules\IAM\Authorization\AbstractShieldResourcePolicy;
use Modules\IAM\Authorization\Concerns\ShieldCrudAbilities;

class CollectionPolicy extends AbstractShieldResourcePolicy
{
    use ShieldCrudAbilities;

    protected const RESOURCE = CollectionResource::class;
}
