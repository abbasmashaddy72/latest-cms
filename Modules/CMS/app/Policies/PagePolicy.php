<?php

declare(strict_types=1);

namespace Modules\CMS\Policies;

use Modules\CMS\Filament\Resources\PageResource;
use Modules\IAM\Authorization\AbstractShieldResourcePolicy;
use Modules\IAM\Authorization\Concerns\ShieldCrudAbilities;

class PagePolicy extends AbstractShieldResourcePolicy
{
    use ShieldCrudAbilities;

    protected const RESOURCE = PageResource::class;
}
