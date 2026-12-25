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
        $timezone = (string) config('app.timezone', 'UTC');
        $dateFormat = config('platform.localization.date_format') ?: 'd M Y';
        $dateTimeFormat = config('platform.localization.date_time_format') ?: 'd M Y h:i A';
        $timeFormat = config('platform.localization.time_format') ?: 'h:i A';

        try {
            if (\Illuminate\Support\Facades\Schema::hasTable('settings')) {
                $loc = app(\Modules\Filament\Settings\LocalizationSettings::class);
                $timezone = $loc->timezone ?: $timezone;
                $dateFormat = $loc->date_format ?: $dateFormat;
                $dateTimeFormat = $loc->date_time_format ?: $dateTimeFormat;
                $timeFormat = $loc->time_format ?: $timeFormat;
            }
        } catch (\Throwable) {
        }

        date_default_timezone_set($timezone);
        config([
            'app.timezone' => $timezone,
            'platform.localization.date_format' => $dateFormat,
            'platform.localization.date_time_format' => $dateTimeFormat,
            'platform.localization.time_format' => $timeFormat,
        ]);
    }
}
