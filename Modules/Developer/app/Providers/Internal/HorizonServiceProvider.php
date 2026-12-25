<?php

declare(strict_types=1);

namespace Modules\Developer\Providers\Internal;

use Illuminate\Support\Facades\Gate;
use Laravel\Horizon\Horizon;
use Laravel\Horizon\HorizonApplicationServiceProvider;
use Modules\Developer\Services\DeveloperAccess;
use Modules\IAM\Models\CentralUser;

class HorizonServiceProvider extends HorizonApplicationServiceProvider
{
    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        parent::boot();
        Horizon::auth(fn ($request): bool => auth('web')->check() && Gate::forUser(auth('web')->user())
            ->allows('viewHorizon'));

        if (filled(config('horizon.notification_email'))) {
            Horizon::routeMailNotificationsTo(config('horizon.notification_email'));
        }
    }

    /**
     * Register the Horizon gate.
     *
     * This gate determines who can access Horizon in non-local environments.
     */
    protected function gate(): void
    {
        Gate::define('viewHorizon', fn ($user): bool => $user instanceof CentralUser && app(DeveloperAccess::class)->allows('view_horizon', $user));
    }
}
