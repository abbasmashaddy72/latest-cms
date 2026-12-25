<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Modules\CMS\Providers\Internal\CMSIntegrationServiceProvider;
use Modules\Developer\Providers\Internal\DeveloperIntegrationServiceProvider;
use Modules\IAM\Providers\Internal\IAMIntegrationServiceProvider;
use Modules\Security\Providers\Internal\SecurityIntegrationServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->register(IAMIntegrationServiceProvider::class);
        $this->app->register(CMSIntegrationServiceProvider::class);
        $this->app->register(DeveloperIntegrationServiceProvider::class);
        $this->app->register(SecurityIntegrationServiceProvider::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
