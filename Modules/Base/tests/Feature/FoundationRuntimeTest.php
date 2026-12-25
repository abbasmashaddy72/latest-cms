<?php

declare(strict_types=1);

namespace Modules\Base\Tests\Feature;

use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use LogicException;
use Modules\Base\Contracts\ActorAuthorizer;
use Modules\Base\Contracts\AuditEmitter;
use Modules\Base\Contracts\ModuleAccess;
use Modules\Base\DTOs\ActorContext;
use Modules\Base\DTOs\AuditRecord;
use Modules\Base\DTOs\ExecutionContext;
use Modules\Base\Models\BaseModel;
use Modules\Base\Models\Country;
use Modules\Base\Modules\ModuleRegistry;
use Modules\Base\Settings\SettingsContext;
use Modules\Base\Settings\SettingsContextResolver;
use Modules\Base\Settings\SettingsScope;
use Modules\Base\Tests\Concerns\CommercialFixtures;
use Modules\Filament\Policies\ActivityPolicy;
use Modules\IAM\Models\CentralUser;
use Modules\Payment\Services\PaymentGateway;
use Modules\Tenant\Database\Seeders\ModuleSeeder;
use Modules\Tenant\Jobs\ProvisionTenant;
use Modules\Tenant\Models\Module;
use Modules\Tenant\Models\Tenant;
use Modules\Tenant\Permissions\CentralPermissionSynchronizer;
use Modules\Tenant\Services\ModuleManager;
use Modules\Tenant\Services\SubscriptionManager;
use Spatie\Activitylog\Models\Activity;
use Spatie\Activitylog\Support\ActivityLogStatus;
use Spatie\Permission\Models\Permission;
use Symfony\Component\Process\Process;
use Tests\Support\TestRecordSeeder;
use Tests\TestCase;

class FoundationRuntimeTest extends TestCase
{
    use CommercialFixtures;

    public function test_deployment_commands_boot_with_cached_configuration(): void
    {
        $directory = $this->app->storagePath('deployment-cache');
        mkdir($directory . '/views', 0700, true);
        $environment = [
            'APP_ENV' => 'production',
            'DB_CONNECTION' => 'sqlite',
            'DB_DATABASE' => ':memory:',
            'DB_URL' => '',
            'BASE_GEOGRAPHY_CONNECTION' => 'geography',
            'GEOGRAPHY_DATABASE' => 'Modules/Base/database/geography/world.sqlite3',
            'CACHE_STORE' => 'array',
            'SESSION_DRIVER' => 'array',
            'MAIL_MAILER' => 'array',
            'QUEUE_CONNECTION' => 'sync',
            'LOG_CHANNEL' => 'stderr',
            'VIEW_COMPILED_PATH' => $directory . '/views',
        ];

        foreach (['APP_CONFIG_CACHE', 'APP_SERVICES_CACHE', 'APP_PACKAGES_CACHE', 'APP_EVENTS_CACHE', 'APP_ROUTES_CACHE'] as $key) {
            $environment[$key] = $directory . '/' . strtolower($key) . '.php';
        }

        foreach ([
            'config:cache',
            'event:cache',
            'route:cache',
            'view:cache',
            'module:list',
            'base:geography:init',
            'config:clear',
        ] as $command) {
            $process = new Process([PHP_BINARY, 'artisan', $command, '--no-interaction'], base_path(), $environment);
            $process->setTimeout(60)->run();

            self::assertSame(0, $process->getExitCode(), $command . ': ' . $process->getOutput() . $process->getErrorOutput());

            if ($command === 'route:cache') {
                self::assertFileExists($environment['APP_ROUTES_CACHE']);
            }

            if ($command === 'module:list') {
                self::assertStringContainsString('Acct', $process->getOutput());
            }
        }
    }

    public function test_real_actor_gate_requires_current_identity_and_permission_separately_from_availability(): void
    {
        Http::preventStrayRequests();
        $actor = TestRecordSeeder::create(CentralUser::class, [
            'id' => 91,
            'name' => 'Fixture Operator',
            'email' => 'foundation@example.test',
        ]);
        Permission::findOrCreate('view_documentation', 'web');
        $this->actingAs($actor, 'web');
        $context = new ExecutionContext(actor: new ActorContext('91', 'web', ['untrusted_ability']));
        self::assertTrue(app(ModuleAccess::class)->decide('base', $context)->allowed());
        self::assertFalse(app(ActorAuthorizer::class)->allows('view_documentation', $context));
        $actor->givePermissionTo('view_documentation');
        self::assertTrue(app(ActorAuthorizer::class)->allows('view_documentation', $context));
        self::assertFalse(app(ActorAuthorizer::class)->allows('untrusted_ability', $context));
        self::assertFalse(app(ActorAuthorizer::class)->allows('view_documentation', new ExecutionContext(actor: new ActorContext('92', 'web'))));
        self::assertFalse(app(ActorAuthorizer::class)->allows('view_documentation', new ExecutionContext('other-tenant', new ActorContext('91', 'web'))));
        self::assertSame('unavailable', app(ModuleAccess::class)->decide('absent', $context)->status);
        self::assertTrue(app(ModuleAccess::class)->decide('portal', $context)->allowed());
        $statusesKey = 'modules.activators.file.statuses-file';
        $originalPath = config($statusesKey, base_path('modules_statuses.json'));
        $temporaryPath = tempnam(sys_get_temp_dir(), 'insure360-modules-');
        $statuses = json_decode(file_get_contents($originalPath), true, 512, JSON_THROW_ON_ERROR);
        $statuses['Portal'] = false;
        file_put_contents($temporaryPath, json_encode($statuses, JSON_THROW_ON_ERROR));

        try {
            config([$statusesKey => $temporaryPath]);
            app(ModuleManager::class)->refreshCurrentContext();
            self::assertSame('module_disabled', app(ModuleAccess::class)->decide('portal', $context)->reason);
        } finally {
            config([$statusesKey => $originalPath]);
            app(ModuleManager::class)->refreshCurrentContext();
            unlink($temporaryPath);
        }
    }

    public function test_existing_tenant_paths_require_entitlement_dependencies_and_active_identity(): void
    {
        $tenant = Tenant::create($this->identity('Foundation'));
        app(SubscriptionManager::class)->subscribe($tenant, $this->plan());
        $manager = app(ModuleManager::class);
        self::assertTrue($manager->forTenant($tenant, 'crm')->allowed());
        self::assertFalse($manager->forTenant($tenant, 'hrm')->allowed());
        self::assertSame('context_mismatch', $manager->decide('crm', new ExecutionContext((string) $tenant->id))->reason);
        $tenant->is_active = false;
        self::assertSame('tenant_inactive', $manager->forTenant($tenant, 'crm')->reason);
        Queue::assertPushed(ProvisionTenant::class, 1);
    }

    public function test_canonical_registry_and_permission_sync_preserve_grants_and_commercial_rows(): void
    {
        self::assertInstanceOf(ModuleRegistry::class, app(ModuleRegistry::class));
        $this->seed(ModuleSeeder::class);
        self::assertSame(count(app(ModuleRegistry::class)->commercial()), Module::count());
        self::assertFalse(Module::whereIn('module_code', [
            'base',
            'filament',
            'tenant',
        ])->exists());
        // The Portal module is now a commercial, independently entitled feature.
        self::assertTrue(Module::query()->where('module_code', 'portal')->exists());
        $actor = TestRecordSeeder::create(CentralUser::class, ['email' => 'grants@example.test']);
        Permission::findOrCreate('retained_custom_ability', 'web');
        $actor->givePermissionTo('retained_custom_ability');
        $first = app(CentralPermissionSynchronizer::class)->sync();
        $count = Permission::count();
        app(CentralPermissionSynchronizer::class)->sync();
        self::assertSame($count, Permission::count());
        self::assertContains('view_documentation', $first);
        self::assertTrue($actor->fresh()->hasPermissionTo('retained_custom_ability'));
        self::assertSame(Country::class, Relation::getMorphedModel('App\Models\Central\Country'));
        self::assertTrue(class_exists('Modules\Payment\Services\PaymentGateway'));
        self::assertInstanceOf(PaymentGateway::class, app(PaymentGateway::class));
    }

    public function test_mandatory_audit_waits_for_commit_is_idempotent_and_is_not_optional_activity(): void
    {
        $record = new AuditRecord('base', 'fixture.created', new ExecutionContext(actor: new ActorContext('operator', 'web')), 'fixed-key', [
            'password' => 'private',
            'amount' => '12.34',
        ]);
        DB::beginTransaction();
        app(AuditEmitter::class)->emit($record);
        self::assertSame(0, DB::table('activity_log')->count());
        DB::commit();
        app(AuditEmitter::class)->emit($record);
        self::assertSame(1, DB::table('activity_log')->count());
        $audit = DB::table('activity_log')->first();
        self::assertSame('mandatory_audit', $audit->log_name);
        self::assertStringNotContainsString('private', $audit->properties);
        self::assertSame('[redacted]', json_decode($audit->properties, true)['changes']['amount']);
        self::assertNotNull($audit->idempotency_key);
    }

    public function test_rollback_emits_no_mandatory_record_and_wrong_context_is_rejected(): void
    {
        DB::beginTransaction();
        app(AuditEmitter::class)->emit(new AuditRecord('base', 'fixture.created', new ExecutionContext, 'rollback'));
        DB::rollBack();
        self::assertSame(0, DB::table('activity_log')->count());
        $this->expectException(LogicException::class);
        app(AuditEmitter::class)->emit(new AuditRecord('base', 'fixture.created', new ExecutionContext('foreign-tenant'), 'wrong-context'));
    }

    public function test_audit_connection_snapshot_cannot_leak_when_context_changes_before_commit(): void
    {
        foreach ([
            'a',
            'b',
        ] as $key) {
            config([
                'database.connections.audit_' . $key => [
                    'driver' => 'sqlite',
                    'database' => ':memory:',
                    'prefix' => '',
                    'foreign_key_constraints' => true,
                ],
            ]);
            $connection = DB::connection('audit_' . $key);
            $previous = DB::getDefaultConnection();
            DB::setDefaultConnection('audit_' . $key);

            try {
                (require module_path('Security', 'database/migrations/2026_10_04_000002_create_activity_log_table.php'))->up();
            } finally {
                DB::setDefaultConnection($previous);
            }
        }
        $resolver = new class implements SettingsContextResolver
        {
            public string $tenant = 'a';

            public function resolve(SettingsScope $scope): SettingsContext
            {
                return new SettingsContext('audit_' . $this->tenant, 'tenant', $this->tenant);
            }
        };
        $this->app->instance(SettingsContextResolver::class, $resolver);
        $this->app->forgetScopedInstances();
        $connection = DB::connection('audit_a');
        $connection->beginTransaction();
        app(AuditEmitter::class)->emit(new AuditRecord('base', 'fixture.created', new ExecutionContext('a'), 'same-key'));
        $resolver->tenant = 'b';
        $connection->commit();
        self::assertSame(1, $connection->table('activity_log')->count());
        self::assertSame(0, DB::connection('audit_b')->table('activity_log')->count());
        app(AuditEmitter::class)->emit(new AuditRecord('base', 'fixture.created', new ExecutionContext('b'), 'same-key'));
        self::assertSame(1, DB::connection('audit_b')->table('activity_log')->count());
    }

    public function test_retention_and_backend_mutation_paths_preserve_mandatory_history(): void
    {
        app(AuditEmitter::class)->emit(new AuditRecord('base', 'fixture.created', new ExecutionContext, 'retained'));
        DB::table('activity_log')->update(['created_at' => now()->subYears(3)]);
        DB::table('activity_log')
            ->insert([
                'description' => 'optional',
                'log_name' => 'model',
                'created_at' => now()->subYears(3),
            ]);
        self::assertSame(0, Artisan::call('activitylog:clean', [
            '--days' => 30,
            '--dry-run' => true,
        ]));
        self::assertSame(2, DB::table('activity_log')->count());
        self::assertSame(0, Artisan::call('activitylog:clean', [
            '--days' => 30,
            '--force' => true,
        ]));
        self::assertSame(1, DB::table('activity_log')->count());
        self::assertSame(1, Artisan::call('activitylog:clean', [
            '--days' => 0,
            '--force' => true,
        ]));
        $policy = new ActivityPolicy;
        $actor = TestRecordSeeder::create(CentralUser::class, ['email' => 'audit-operator@example.test']);

        foreach ([
            'view_activity',
            'update_activity',
            'delete_activity',
            'force_delete_activity',
        ] as $ability) {
            Permission::findOrCreate($ability, 'web');
        }
        $actor->givePermissionTo([
            'view_activity',
            'update_activity',
            'delete_activity',
            'force_delete_activity',
        ]);
        $this->actingAs($actor, 'web');
        $audit = Activity::first();
        self::assertTrue($policy->view($actor, $audit));
        $optional = new Activity([
            'description' => 'optional',
            'idempotency_key' => null,
        ]);
        self::assertTrue($policy->update($actor, $optional));
        self::assertTrue($policy->delete($actor, $optional));
        self::assertFalse($policy->update($actor, $audit));
        self::assertFalse($policy->delete($actor, $audit));
        self::assertFalse($policy->forceDelete($actor, $audit));
        self::assertFalse($policy->deleteAny($actor));
    }

    public function test_model_activity_opt_out_and_secret_exclusions_do_not_disable_mandatory_audit(): void
    {
        config(['activitylog.enabled' => true]);
        app(ActivityLogStatus::class)->enable();
        DB::connection()
            ->getSchemaBuilder()
            ->create('foundation_records', function (Blueprint $table): void {
                $table->id();
                $table->string('label');
                $table->string('password');
                $table->text('private_value');
                $table->timestamps();
            });
        $model = new class extends BaseModel
        {
            protected $table = 'foundation_records';

            protected $fillable = [
                'label',
                'password',
                'private_value',
            ];

            public bool $logging = true;

            protected function casts(): array
            {
                return ['private_value' => 'encrypted'];
            }

            protected function shouldLogActivity(): bool
            {
                return $this->logging;
            }
        };
        $model->fill([
            'label' => 'visible',
            'password' => 'secret-password',
            'private_value' => 'secret-cipher',
        ])->save();
        self::assertSame(1, Activity::count());
        self::assertStringNotContainsString('secret-password', Activity::first()->properties->toJson());
        self::assertStringNotContainsString('secret-cipher', Activity::first()->properties->toJson());
        $model->logging = false;
        $model->setAttribute('label', 'unlogged');
        $model->save();
        self::assertSame(1, Activity::count());
        app(AuditEmitter::class)->emit(new AuditRecord('base', 'fixture.updated', new ExecutionContext, 'mandatory'));
        self::assertSame(2, Activity::count());
    }
}
