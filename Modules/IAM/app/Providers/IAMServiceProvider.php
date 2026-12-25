<?php

declare(strict_types=1);

namespace Modules\IAM\Providers;

use BezhanSalleh\FilamentShield\Facades\FilamentShield;
use BezhanSalleh\FilamentShield\FilamentShieldPlugin;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\ForceDeleteBulkAction;
use Filament\Actions\RestoreBulkAction;
use Filament\Facades\Filament;
use Filament\Widgets\Widget;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Jeffgreco13\FilamentBreezy\Livewire\BrowserSessions;
use Jeffgreco13\FilamentBreezy\Livewire\PersonalInfo;
use Jeffgreco13\FilamentBreezy\Livewire\SanctumTokens;
use Jeffgreco13\FilamentBreezy\Livewire\TwoFactorAuthentication;
use Jeffgreco13\FilamentBreezy\Livewire\UpdatePassword;
use Livewire\Livewire;
use Modules\Base\Contracts\ExternalSessionAccess;
use Modules\Base\Contracts\ModulePermissionCatalogue;
use Modules\Base\Contracts\PermissionMigration;
use Modules\Base\Contracts\ResourcePermissionNames;
use Modules\Base\Modules\ModuleDefinition;
use Modules\Base\Modules\ModuleRegistry;
use Modules\Base\Modules\ModuleServiceProvider;
use Modules\Base\Providers\Concerns\RegistersModelPolicies;
use Modules\Filament\Contracts\PermissionDiscovery;
use Modules\IAM\Auth\IndexedEloquentUserProvider;
use Modules\IAM\Authorization\ActorBoundary;
use Modules\IAM\Authorization\AuthorizedBatch;
use Modules\IAM\Authorization\IndexedPermissionRegistrar;
use Modules\IAM\Authorization\PermissionIdentifier;
use Modules\IAM\Authorization\PermissionMigrator;
use Modules\IAM\Authorization\PolicyInspector;
use Modules\IAM\Authorization\ShieldPermissionCatalogue;
use Modules\IAM\Authorization\ShieldPermissionDiscovery;
use Modules\IAM\Authorization\ShieldResourcePermission;
use Modules\IAM\Console\AuditFilamentAccess;
use Modules\IAM\Console\GeneratePermissions;
use Modules\IAM\Console\RecoverAccountSetup;
use Modules\IAM\Console\SyncPermissionsAfterDatabaseCommand;
use Modules\IAM\Contracts\AccountInvitation;
use Modules\IAM\Contracts\AuthorizationInspector;
use Modules\IAM\Contracts\ExternalGrantPolicy;
use Modules\IAM\Database\Seeders\IAMDatabaseSeeder;
use Modules\IAM\Diagnostics\AuthenticationDiagnostics;
use Modules\IAM\Models\BaseUser;
use Modules\IAM\Models\CentralUser;
use Modules\IAM\Models\Permission;
use Modules\IAM\Models\Role;
use Modules\IAM\Models\TenantUser;
use Modules\IAM\Policies\RolePolicy;
use Modules\IAM\Policies\UserPolicy;
use Modules\IAM\Services\ExternalAccountSessions;
use Modules\IAM\Services\NullExternalGrantPolicy;
use Modules\IAM\Services\TenantAccessMailService;
use Modules\IAM\Shield\OwnedShieldPlugin;
use Modules\Tenant\Contracts\TenantAccess;
use Modules\Tenant\Dashboard\TenantUsageRegistry;
use Modules\Tenant\Events\PermissionsSynchronized;
use Spatie\Permission\PermissionRegistrar;

class IAMServiceProvider extends ModuleServiceProvider
{
    use RegistersModelPolicies;

    protected string $moduleKey = 'iam';

    protected bool $moduleDefaultConfig = false;

    protected string $moduleName = 'IAM';

    protected string $moduleNameLower = 'iam';

    protected function registerModule(): void
    {
        $this->app->alias(ShieldPermissionCatalogue::class, ModulePermissionCatalogue::class);
        $this->app->alias(PermissionMigrator::class, PermissionMigration::class);
        $this->app->alias(ShieldPermissionDiscovery::class, PermissionDiscovery::class);
        $this->app->scoped(ActorBoundary::class);
        $this->app->bind(ExternalSessionAccess::class, ExternalAccountSessions::class);
        $this->app->bindIf(ExternalGrantPolicy::class, NullExternalGrantPolicy::class);
        $this->app->bind(FilamentShieldPlugin::class, OwnedShieldPlugin::class);
        config(['permission.models.role' => Role::class, 'permission.models.permission' => Permission::class]);
        $this->app->extend(PermissionRegistrar::class, fn (PermissionRegistrar $registrar): PermissionRegistrar => $registrar::class === PermissionRegistrar::class
            ? $this->app->make(IndexedPermissionRegistrar::class)
            : $registrar);
        $this->app->singleton(PermissionIdentifier::class);
        $this->app->bind(ResourcePermissionNames::class, fn () => $this->app->make(PermissionIdentifier::class));
        $this->app->bind(AuthorizationInspector::class, PolicyInspector::class);
        $this->app->bind(TenantAccess::class, TenantAccessMailService::class);
        $this->app->bind(AccountInvitation::class, TenantAccessMailService::class);
        $this->mergeConfigFrom(module_path('IAM', 'config/config.php'), 'iam');
    }

    protected function bootModule(): void
    {
        $this->app->make('view')->prependNamespace('filament-breezy', module_path('IAM', 'resources/views/vendor/filament-breezy'));

        $catalogue = app(ShieldPermissionCatalogue::class);

        foreach (config('insure360-shield.modules', []) as $module) {
            foreach ($module['resources'] as $class => $definition) {
                config(['filament-shield.resources.manage.' . $class => array_map(Str::camel(...), $catalogue->resourcePrefixes($class, $definition))]);
            }
        }
        foreach (['resources', 'pages', 'widgets'] as $kind) {
            config(['filament-shield.' . $kind . '.exclude' => array_values(array_unique([
                ...(array) config('filament-shield.' . $kind . '.exclude', []),
                ...array_keys(config('insure360-shield.custom_access_surfaces.' . $kind, [])),
            ]))]);
        }

        // Module middleware resolves snapshot aliases before the panel boots its profile plugin.
        foreach ([
            'personal_info' => PersonalInfo::class,
            'update_password' => UpdatePassword::class,
            'two_factor_authentication' => TwoFactorAuthentication::class,
            'browser_sessions' => BrowserSessions::class,
            'sanctum_tokens' => SanctumTokens::class,
        ] as $name => $component) {
            Livewire::component($name, $component);
        }

        AuthenticationDiagnostics::register();
        Event::listen(Login::class, function ($event): void {
            if (in_array($event->guard, ExternalAccountSessions::GUARDS, true) && request()->hasSession()) {
                $sessions = app(ExternalAccountSessions::class);

                if (! auth($event->guard)->viaRemember()) {
                    $event->user->newQuery()
                        ->whereKey($event->user->getKey())
                        ->update(['remember_authorization_hash' => $event->remember ? $sessions->fingerprint($event->guard, $event->user) : null]);
                }
                $sessions->stamp(request(), $event->guard, $event->user);
            }
        });
        $this->commands([RecoverAccountSetup::class, GeneratePermissions::class, AuditFilamentAccess::class]);

        if ($this->app->runningInConsole()) {
            Event::listen(CommandFinished::class, [SyncPermissionsAfterDatabaseCommand::class, 'handle']);
        }
        $this->app->booted(fn () => $this->app->make(Schedule::class)
            ->command('iam:recover-account-setup --dispatch')
            ->everyFiveMinutes()
            ->withoutOverlapping()
            ->onOneServer());
        Auth::provider('indexed-eloquent', fn ($app, array $config) => new IndexedEloquentUserProvider($app['hash'], $config['model']));
        $this->registerModelPolicies();

        foreach ([
            DeleteBulkAction::class => 'delete',
            ForceDeleteBulkAction::class => 'forceDelete',
            RestoreBulkAction::class => 'restore',
        ] as $class => $ability) {
            $class::configureUsing(function ($action) use ($ability): void {
                $action->action(function (Collection $records) use ($action, $ability): void {
                    $actor = Filament::auth()->user();
                    abort_unless($actor !== null, 403);
                    app(AuthorizedBatch::class)->run($actor, $ability, $records, fn ($fresh) => $fresh->each(fn ($record) => $record->{$ability}()));
                    $action->success();
                });
            }, isImportant: true);
        }
        FilamentShield::buildPermissionKeyUsing(function (string $entity, ?string $affix, string $subject): ?string {
            if ($entity === 'custom') {
                return $subject;
            }

            if (is_subclass_of($entity, \Filament\Resources\Resource::class)) {
                return ShieldResourcePermission::name($entity, Str::snake((string) $affix));
            }

            $kind = is_subclass_of($entity, Widget::class) ? 'widgets' : 'pages';
            $catalogue = app(ShieldPermissionCatalogue::class);
            $definition = $catalogue->definition($entity, $kind);

            return $definition === null ? null : ($catalogue->names($definition)[0] ?? null);
        });
        Event::listen(PermissionsSynchronized::class, function ($event): void {
            $role = Role::firstOrCreate([
                'name' => config('filament-shield.super_admin.name'),
                'guard_name' => 'tenant',
            ]);
            $role->givePermissionTo($event->permissions);
        });
        Event::listen(PasswordReset::class, function ($event): void {
            if ($event->user instanceof BaseUser) {
                $event->user->forceFill(['force_renew_password' => false])->save();
            }
        });
        app(TenantUsageRegistry::class)->register('iam', fn ($tenant): ?array => $tenant->hasModule('iam') ? [__('iam::navigations.users') => TenantUser::count()] : null);
        app(ModuleRegistry::class)->contribute(new ModuleDefinition(key: 'iam', label: 'Identity & Access', dependencies: [], permissions: app(ShieldPermissionCatalogue::class)->forModule('iam'), migrationPaths: [module_path('IAM', 'database/migrations')], seeders: [IAMDatabaseSeeder::class], panelId: null));

        // Only root migrations are loaded here. Tenant migrations remain under
        // database/migrations/tenant and are run by the tenancy migrator.

        Relation::morphMap([
            'central_user' => CentralUser::class,
            'tenant_user' => TenantUser::class,
        ]);
    }

    protected function modelPolicies(): array
    {
        return [
            CentralUser::class => UserPolicy::class,
            TenantUser::class => UserPolicy::class,
            \Spatie\Permission\Models\Role::class => RolePolicy::class,
            Role::class => RolePolicy::class,
        ];
    }
}
