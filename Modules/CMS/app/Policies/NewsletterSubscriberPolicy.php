<?php

declare(strict_types=1);

namespace Modules\CMS\Policies;

use Modules\CMS\Filament\Resources\NewsletterSubscriberResource;
use Modules\IAM\Authorization\AbstractShieldResourcePolicy;
use Modules\IAM\Authorization\Concerns\ShieldCrudAbilities;

class NewsletterSubscriberPolicy extends AbstractShieldResourcePolicy
{
    use ShieldCrudAbilities;

    protected const RESOURCE = NewsletterSubscriberResource::class;
}
