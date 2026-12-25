<?php

declare(strict_types=1);

namespace Modules\Security\Providers;

use Illuminate\Support\Facades\Gate;
use Modules\Base\Contracts\SensitiveOperationAudit;
use Modules\Base\Modules\ModuleServiceProvider;
use Modules\Security\Console\CleanBlacklistedIps;
use Modules\Security\Console\ModuleStatus;
use Modules\Security\Console\PruneSecurity;
use Modules\Security\Console\SecurityDigest;
use Modules\Security\Contracts\FindingSource;
use Modules\Security\Contracts\ImpersonationGateway;
use Modules\Security\Contracts\MalwareScanner;
use Modules\Security\Contracts\UploadValidator;
use Modules\Security\Filament\Widgets\CriticalIncidents;
use Modules\Security\Filament\Widgets\ImpersonationActivity;
use Modules\Security\Filament\Widgets\SecurityTrends;
use Modules\Security\Input\ClamAvScanner;
use Modules\Security\Input\UploadGuard;
use Modules\Security\Models\BlacklistedIp;
use Modules\Security\Models\WhitelistedIp;
use Modules\Security\Policies\BlacklistedIpPolicy;
use Modules\Security\Policies\WhitelistedIpPolicy;
use Modules\Base\Contracts\PrivateMediaAccess;
use Modules\Security\Contracts\SecurityNotifier;
use Modules\Security\Services\CentralSecurityNotifier;
use Modules\Security\Services\ImpersonationService;
use Modules\Security\Services\OwnedPrivateMediaAccess;
use Modules\Security\Services\SecurityFindings;
use Modules\Security\Services\SensitiveAudit;

class SecurityServiceProvider extends ModuleServiceProvider
{
    protected string $moduleKey = 'security';

    protected function registerModule(): void
    {
        $this->app->bind(SecurityNotifier::class, CentralSecurityNotifier::class);
        $this->app->bind(PrivateMediaAccess::class, OwnedPrivateMediaAccess::class);
        $this->app->bind(SensitiveOperationAudit::class, SensitiveAudit::class);
        $this->app->bind(ImpersonationGateway::class, ImpersonationService::class);
        $this->app->bind(FindingSource::class, SecurityFindings::class);
        $this->app->scoped(UploadGuard::class);
        $this->app->bind(UploadValidator::class, fn () => $this->app->make(UploadGuard::class));

        if (! $this->app->bound(MalwareScanner::class)) {
            $this->app->bind(MalwareScanner::class, ClamAvScanner::class);
        }
    }

    protected function bootModule(): void
    {
        $compactWidgets = 'filament-infrastructure.dashboard.auto_stat_layout.compact_widgets';
        config([$compactWidgets => config($compactWidgets, []) + [
            SecurityTrends::class => 1,
            CriticalIncidents::class => 1,
            ImpersonationActivity::class => 1,
        ]]);

        Gate::policy(BlacklistedIp::class, BlacklistedIpPolicy::class);
        Gate::policy(WhitelistedIp::class, WhitelistedIpPolicy::class);
        $this->commands([
            ModuleStatus::class,
            CleanBlacklistedIps::class,
            PruneSecurity::class,
            SecurityDigest::class,
        ]);
    }
}
