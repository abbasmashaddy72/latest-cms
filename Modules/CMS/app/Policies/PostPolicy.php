<?php

declare(strict_types=1);

namespace Modules\CMS\Policies;

use Modules\CMS\Filament\Resources\PostResource;
use Modules\IAM\Authorization\AbstractShieldResourcePolicy;
use Modules\IAM\Authorization\Concerns\ShieldCrudAbilities;

class PostPolicy extends AbstractShieldResourcePolicy
{
    use ShieldCrudAbilities;

    protected const RESOURCE = PostResource::class;
}
