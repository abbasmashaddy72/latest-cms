<?php

declare(strict_types=1);

namespace Modules\Base\Providers;

use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Modules\Base\Console\CleanModelActivity;
use Modules\Base\Console\InitializeGeography;
use Modules\Base\Contracts\ActorAuthorizer;
use Modules\Base\Contracts\AuditEmitter;
use Modules\Base\Contracts\ContextProvider;
use Modules\Base\Contracts\CurrencyContext;
use Modules\Base\Contracts\DiagnosticRecorder;
use Modules\Base\Contracts\DiagnosticSink;
use Modules\Base\Contracts\ExternalSessionAccess;
use Modules\Base\Contracts\FeatureAccess;
use Modules\Base\Contracts\ModuleAccess;
use Modules\Base\Contracts\TenantIdentifier;
use Modules\Base\Database\ModulePostgresConnection;
use Modules\Base\Database\OwnedMigrator;
use Modules\Base\Database\SeederExecution;
use Modules\Base\Diagnostics\ActivityAuditEmitter;
use Modules\Base\Diagnostics\DiagnosticPolicy;
use Modules\Base\Diagnostics\LazyDiagnostics;
use Modules\Base\Diagnostics\LogDiagnosticSink;
use Modules\Base\Diagnostics\Redactor;
use Modules\Base\Models\City;
use Modules\Base\Models\Concerns\PreservesBusinessHistory;
use Modules\Base\Models\Concerns\RetainsBusinessRecord;
use Modules\Base\Models\Country;
use Modules\Base\Models\DynamicAttribute;
use Modules\Base\Models\DynamicAttributeValue;
use Modules\Base\Models\State;
use Modules\Base\Modules\ModuleServiceProvider;
use Modules\Base\Providers\Internal\DiagnosticsServiceProvider;
use Modules\Base\Settings\CentralSettingsContextResolver;
use Modules\Base\Settings\SettingsContextResolver;
use Modules\Base\Support\CentralContextProvider;
use Modules\Base\Support\DefaultCurrencyContext;
use Modules\Base\Support\DenyActorAuthorizer;
use Modules\Base\Support\DenyExternalSessionAccess;
use Modules\Base\Support\NullTenantIdentifier;
use Modules\Base\Support\AllowEnabledFeatureAccess;
use Modules\Base\Support\EnabledModulesAccess;
use Spatie\Activitylog\Commands\CleanActivitylogCommand;

class BaseServiceProvider extends ModuleServiceProvider
{
    protected string $moduleKey = 'base';

    protected bool $moduleDefaultConfig = false;

    protected function registerModule(): void
    {
        Connection::resolverFor('pgsql', static fn ($pdo, $database, $prefix, $config): ModulePostgresConnection => new ModulePostgresConnection($pdo, $database, $prefix, $config));

        $this->app->extend('migrator', fn ($migrator, $app): OwnedMigrator => new OwnedMigrator(
            $migrator->getRepository(),
            $app['db'],
            $app['files'],
            $app['events'],
        ));
        $this->app->scoped(SeederExecution::class);
        $this->mergeConfigFrom(module_path('Base', 'config/config.php'), 'base');

        foreach ([
            FeatureAccess::class => AllowEnabledFeatureAccess::class,
            ModuleAccess::class => EnabledModulesAccess::class,
            ActorAuthorizer::class => DenyActorAuthorizer::class,
            ExternalSessionAccess::class => DenyExternalSessionAccess::class,
            ContextProvider::class => CentralContextProvider::class,
            TenantIdentifier::class => NullTenantIdentifier::class,
            AuditEmitter::class => ActivityAuditEmitter::class,
            DiagnosticSink::class => LogDiagnosticSink::class,
        ] as $contract => $implementation) {
            if (! $this->app->bound($contract)) {
                $this->app->scoped($contract, $implementation);
            }
        }

        if (! $this->app->bound(DiagnosticRecorder::class)) {
            $this->app->scoped(DiagnosticRecorder::class, fn ($app): LazyDiagnostics => new LazyDiagnostics(
                $app->make(DiagnosticPolicy::class),
                $app->make(DiagnosticSink::class),
                $app->make(Redactor::class),
                fn (): int => (int) config('diagnostics.max_events', 100),
            ));
        }
        $this->app->bind(DiagnosticPolicy::class, fn (): DiagnosticPolicy => new DiagnosticPolicy(fn (): array => (array) config('diagnostics', [])));
        $this->app->register(DiagnosticsServiceProvider::class);
        $this->app->bind(CleanActivitylogCommand::class, CleanModelActivity::class);

        if (! $this->app->bound(SettingsContextResolver::class)) {
            $this->app->bind(SettingsContextResolver::class, CentralSettingsContextResolver::class);
        }

        if (! $this->app->bound(CurrencyContext::class)) {
            $this->app->bind(CurrencyContext::class, DefaultCurrencyContext::class);
        }
    }

    protected function bootModule(): void
    {
        Gate::before(function ($actor, string $ability, array $arguments): ?bool {
            if (! in_array($ability, ['delete', 'deleteAny', 'forceDelete', 'forceDeleteAny'], true)) {
                return null;
            }

            $subject = $arguments[0] ?? null;

            if (! $subject instanceof Model && (! is_string($subject) || ! is_subclass_of($subject, Model::class))) {
                return null;
            }

            $traits = class_uses_recursive($subject);

            if (in_array($ability, ['forceDelete', 'forceDeleteAny'], true)
                && in_array(PreservesBusinessHistory::class, $traits, true)) {
                return false;
            }

            return in_array($ability, ['delete', 'deleteAny', 'forceDelete', 'forceDeleteAny'], true)
                && in_array(RetainsBusinessRecord::class, $traits, true) ? false : null;
        });

        $this->commands([CleanModelActivity::class]);
        Relation::morphMap([
            'App\Models\Central\Country' => Country::class,
            'App\Models\Central\State' => State::class,
            'App\Models\Central\City' => City::class,
            'App\Models\DynamicAttribute' => DynamicAttribute::class,
            'App\Models\DynamicAttributeValue' => DynamicAttributeValue::class,
        ], false);
        $this->commands([InitializeGeography::class]);

        Blade::anonymousComponentPath(module_path('Base', 'resources/views/components'));
    }
}
