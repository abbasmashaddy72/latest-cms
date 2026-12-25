<?php

declare(strict_types=1);

namespace Modules\Security\Providers\Internal;

use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Modules\Acct\Models\Transaction;
use Modules\Base\Contracts\PrivateMediaAccess;
use Modules\Base\Modules\ManifestLoader;
use Modules\Base\Modules\ModuleRegistry;
use Modules\IAM\Models\CentralUser;
use Modules\IAM\Models\TenantUser;
use Modules\Security\Contracts\ImpersonationBroker;
use Modules\Security\Contracts\SecurityNotifier;
use Modules\Security\Observers\SensitiveModelObserver;
use Modules\Security\Services\CentralSecurityNotifier;
use Modules\Security\Services\ImpersonationService;
use Modules\Security\Services\OwnedPrivateMediaAccess;
use Modules\Security\Services\SecurityRecorder;
use Modules\Security\Services\StanclImpersonationBroker;
use Modules\Tenant\Models\Tenant;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class SecurityIntegrationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(SecurityNotifier::class, CentralSecurityNotifier::class);
        $this->app->bind(ImpersonationBroker::class, StanclImpersonationBroker::class);
        $this->app->bind(PrivateMediaAccess::class, OwnedPrivateMediaAccess::class);
    }

    public function boot(): void
    {
        $registry = app(ModuleRegistry::class);
        $enabled = (new ManifestLoader(base_path('Modules')))->enabled((string) config('modules.activators.file.statuses-file', base_path('modules_statuses.json')), $registry);

        if (in_array('security', $enabled, true)) {
            Event::listen(Logout::class, fn () => app(ImpersonationService::class)->end(request()));
            Event::listen(Failed::class, fn ($event) => app(SecurityRecorder::class)->record('authentication.failed', [
                'guard' => $event->guard,
                'ip' => request()->ip(),
            ]));
        }

        foreach ([
            CentralUser::class => [
                'password.change',
                ['password'],
                false,
            ],
            TenantUser::class => [
                'password.change',
                ['password'],
                false,
            ],
            Role::class => [
                'role.change',
                [],
                false,
            ],
            Permission::class => [
                'permission.change',
                [],
                false,
            ],
            \Modules\IAM\Models\Role::class => ['role.change', [], false],
            \Modules\IAM\Models\Permission::class => ['permission.change', [], false],
            Tenant::class => [
                'tenant.delete',
                [],
                true,
            ],
            Transaction::class => [
                'financial.reversal',
                [
                    'status',
                    'credit',
                    'debit',
                    'paid_amount',
                ],
                false,
            ],
        ] as $model => [$operation, $fields, $delete]) {
            $observer = new SensitiveModelObserver($operation, $fields, $delete);
            $model::updating(fn ($record) => $observer->updating($record));
            $model::updated(fn ($record) => $observer->completed($record));
            $model::deleting(fn ($record) => $observer->deleting($record));
            $model::deleted(fn ($record) => $observer->completed($record));
        }
        $financialDelete = new SensitiveModelObserver('financial.reversal', [], true);
        Transaction::deleting(fn ($record) => $financialDelete->deleting($record));
        Transaction::deleted(fn ($record) => $financialDelete->completed($record));
    }
}
