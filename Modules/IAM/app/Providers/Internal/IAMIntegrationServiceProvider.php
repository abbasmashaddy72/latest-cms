<?php

declare(strict_types=1);

namespace Modules\IAM\Providers\Internal;

use Illuminate\Support\ServiceProvider;
use Modules\Base\Contracts\ActorAuthorizer;
use Modules\Base\Contracts\CentralActorAuthorizer;
use Modules\IAM\Authorization\CentralActorCapabilities;
use Modules\IAM\Authorization\FoundationActorAuthorizer;

class IAMIntegrationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(ActorAuthorizer::class, FoundationActorAuthorizer::class);
        $this->app->scoped(CentralActorAuthorizer::class, CentralActorCapabilities::class);
    }
}
