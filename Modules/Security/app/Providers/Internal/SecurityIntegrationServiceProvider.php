<?php

declare(strict_types=1);

namespace Modules\Security\Providers\Internal;

use Illuminate\Auth\Events\Failed;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Modules\Base\Contracts\PrivateMediaAccess;
use Modules\Base\Modules\ManifestLoader;
use Modules\Base\Modules\ModuleRegistry;
use Modules\IAM\Models\CentralUser;
use Modules\Security\Contracts\SecurityNotifier;
use Modules\Security\Observers\SensitiveModelObserver;
use Modules\Security\Services\CentralSecurityNotifier;
use Modules\Security\Services\OwnedPrivateMediaAccess;
use Modules\Security\Services\SecurityRecorder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class SecurityIntegrationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(SecurityNotifier::class, CentralSecurityNotifier::class);
        $this->app->bind(PrivateMediaAccess::class, OwnedPrivateMediaAccess::class);
    }

    public function boot(): void
    {
        $registry = app(ModuleRegistry::class);
        $enabled = (new ManifestLoader(base_path('Modules')))->enabled((string) config('modules.activators.file.statuses-file', base_path('modules_statuses.json')), $registry);

        if (in_array('security', $enabled, true)) {
            Event::listen(Failed::class, fn ($event) => app(SecurityRecorder::class)->record('authentication.failed', [
                'guard' => $event->guard,
                'ip' => request()->ip(),
            ]));
        }

        foreach ([
            CentralUser::class => ['password.change', ['password'], false],
            Role::class => ['role.change', [], false],
            Permission::class => ['permission.change', [], false],
            \Modules\IAM\Models\Role::class => ['role.change', [], false],
            \Modules\IAM\Models\Permission::class => ['permission.change', [], false],
        ] as $model => [$operation, $fields, $delete]) {
            $observer = new SensitiveModelObserver($operation, $fields, $delete);
            $model::updating(fn ($record) => $observer->updating($record));
            $model::updated(fn ($record) => $observer->completed($record));
            $model::deleting(fn ($record) => $observer->deleting($record));
            $model::deleted(fn ($record) => $observer->completed($record));
        }
    }
}
