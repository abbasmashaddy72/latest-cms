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
        date_default_timezone_set((string) config('app.timezone', 'UTC'));
        config([
            'platform.localization.date_format' => config('platform.localization.date_format') ?: 'd M Y',
            'platform.localization.date_time_format' => config('platform.localization.date_time_format') ?: 'd M Y h:i A',
            'platform.localization.time_format' => config('platform.localization.time_format') ?: 'h:i A',
        ]);
    }
}
