<?php

declare(strict_types=1);

namespace Modules\CMS\Policies;

use Modules\CMS\Filament\Resources\CategoryResource;
use Modules\IAM\Authorization\AbstractShieldResourcePolicy;
use Modules\IAM\Authorization\Concerns\ShieldCrudAbilities;

class CategoryPolicy extends AbstractShieldResourcePolicy
{
    use ShieldCrudAbilities;

    protected const RESOURCE = CategoryResource::class;
}
