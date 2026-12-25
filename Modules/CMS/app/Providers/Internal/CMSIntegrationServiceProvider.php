<?php

declare(strict_types=1);

namespace Modules\CMS\Providers\Internal;

use Illuminate\Support\ServiceProvider;
use Modules\Base\Contracts\PublicMediaAccess;
use Modules\CMS\Contracts\PublicationAlerts;
use Modules\CMS\Contracts\PublicPlanCatalogue;
use Modules\CMS\Security\PublishedMediaAccess;
use Modules\CMS\Services\PublicationAlertsAdapter;
use Modules\CMS\Services\PublicPlanCatalogueAdapter;

class CMSIntegrationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(PublicPlanCatalogue::class, PublicPlanCatalogueAdapter::class);
        $this->app->bind(PublicationAlerts::class, PublicationAlertsAdapter::class);
        $this->app->bind(PublicMediaAccess::class, PublishedMediaAccess::class);
    }
}
