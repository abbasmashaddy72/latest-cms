<?php

declare(strict_types=1);

namespace Modules\Filament\Tests\Feature;

use Filament\Actions\Imports\ImportColumn;
use Filament\Actions\Imports\Importer;
use Filament\Actions\Imports\Models\Import;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Base\Tests\Concerns\CommercialFixtures;
use Modules\Filament\Actions\Imports\Jobs\ImportCsv;
use Modules\HRM\Filament\Imports\AttendanceImporter;
use Modules\HRM\Models\Attendance;
use Modules\HRM\Models\Employee;
use Modules\IAM\Models\AuthorizationScope;
use Modules\IAM\Models\TenantUser;
use Modules\InCore\Filament\Imports\AgentImporter;
use Modules\InCore\Filament\Imports\CustomerImporter;
use Modules\InCore\Filament\Imports\OldPolicyImporter;
use Modules\InCore\Filament\Imports\SubAgentImporter;
use Modules\InCore\Models\Agent;
use Modules\InCore\Models\Customer;
use Modules\InCore\Models\OldPolicy;
use Modules\InCore\Models\PolicyType;
use Modules\InCore\Models\SubAgent;
use Modules\InCore\Services\InsuranceLineRegistry;
use Modules\InHealth\Filament\Imports\HealthPolicyImporter;
use Modules\InLife\Filament\Imports\LifePolicyImporter;
use Modules\InMotor\Filament\Imports\MotorPolicyImporter;
use Modules\InMotor\Filament\Imports\VehicleImporter;
use Modules\InMotor\Models\Vehicle;
use Modules\InSME\Filament\Imports\SmePolicyImporter;
use Modules\Tenant\Models\Tenant;
use Modules\Tenant\Models\TenantBranch;
use Modules\Tenant\Services\SubscriptionManager;
use Modules\Tenant\Services\TenantMigrationCatalog;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use ReflectionProperty;
use Spatie\Permission\Models\Permission;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\TestRecordSeeder;
use Tests\TestCase;
use UnhandledMatchError;

#[Group('slow')]
class QueuedImportAuthorizationTest extends TestCase
{
    use CommercialFixtures {
        setUp as setUpCommercial;
    }

    private Tenant $context;

    private TenantUser $actor;

    protected function setUp(): void
    {
        $this->setUpCommercial();
        config(['tenancy.bootstrappers' => []]);
        $this->context = Tenant::create($this->identity('csv-guard'));
        app(SubscriptionManager::class)->subscribe($this->context, $this->plan(['enabled_modules' => ['motor', 'health', 'life', 'sme', 'hrm']]));
        $this->context->branches()->firstOrFail();
        config(['database.connections.tenant' => config('database.connections.sqlite')]);
        DB::purge('tenant');
        config(['database.default' => 'tenant']);
        self::assertSame(0, Artisan::call('migrate', [
            '--database' => 'tenant',
            '--path' => app(TenantMigrationCatalog::class)->files(),
            '--realpath' => true,
            '--force' => true,
        ]));
        tenancy()->initialize($this->context);
        config(['database.default' => 'tenant']);
        $this->actor = TestRecordSeeder::create(TenantUser::class, ['is_active' => true, 'branch_id' => 1]);
        $this->actingAs($this->actor, 'tenant');
        $this->grant([
            'import_customer',
            'update_customer',
            'view_all_customer',
            'view_employee',
            'view_any_employee',
            'view_all_employee',
        ]);
    }

    public static function revocations(): array
    {
        return array_map(fn ($key) => [$key], ['permission', 'actor', 'module', 'tenant']);
    }

    public static function importers(): array
    {
        return [
            [AgentImporter::class, 'import_agent', 'incore'],
            [CustomerImporter::class, 'import_customer', 'incore'],
            [SubAgentImporter::class, 'import_sub::agent', 'incore'],
            [OldPolicyImporter::class, 'import_old::policy', 'incore'],
            [VehicleImporter::class, 'import_vehicle', 'motor'],
            [MotorPolicyImporter::class, 'create_motor::policy', 'motor'],
            [HealthPolicyImporter::class, 'create_health::policy', 'health'],
            [LifePolicyImporter::class, 'create_life::policy', 'life'],
            [SmePolicyImporter::class, 'create_sme::policy', 'sme'],
            [AttendanceImporter::class, 'create_attendance', 'hrm'],
        ];
    }

    public static function scopedImporters(): array
    {
        return array_values(array_filter(self::importers(), fn ($entry) => in_array($entry[0], [
            CustomerImporter::class,
            SubAgentImporter::class,
            MotorPolicyImporter::class,
            HealthPolicyImporter::class,
            LifePolicyImporter::class,
            SmePolicyImporter::class,
            AttendanceImporter::class,
        ], true)));
    }

    #[DataProvider('revocations')]
    public function test_serialized_customer_import_blocks_changed_access_and_resumes(string $kind): void
    {
        [$import, $job] = $this->job([['name' => 'CSV CUSTOMER', 'email' => 'csv@example.test']]);
        $job = unserialize(serialize($job));
        $subscription = $this->context->subscriptions()->firstOrFail();
        $module = $subscription->modules()->where('module_code', 'incore')->firstOrFail();
        match ($kind) {
            'permission' => $this->actor->revokePermissionTo('import_customer'),
            'actor' => $this->actor->newQuery()
                ->whereKey($this->actor->id)
                ->update(['is_active' => false]),
            'module' => $subscription->modules()->detach($module->id),
            'tenant' => $this->context->update(['is_active' => false]),
            default => throw new UnhandledMatchError,
        };
        $this->assertBlocked(fn () => $job->handle());
        self::assertSame(0, Customer::withoutGlobalScopes()->count());
        self::assertSame(0, $import->fresh()->successful_rows);
        self::assertSame(0, $import->fresh()->processed_rows);
        match ($kind) {
            'permission' => $this->actor->givePermissionTo('import_customer'),
            'actor' => $this->actor->newQuery()
                ->whereKey($this->actor->id)
                ->update(['is_active' => true]),
            'module' => $subscription->modules()->attach($module->id),
            'tenant' => $this->context->update(['is_active' => true]),
        };
        $job->handle();
        self::assertSame(1, Customer::count());
        self::assertSame('csv@example.test', Customer::firstOrFail()->email);
        self::assertSame(1, $import->fresh()->successful_rows);
    }

    public function test_import_restores_worker_guard_and_actor_after_success(): void
    {
        [$import, $job] = $this->job([['name' => 'POSITIVE CSV', 'email' => 'positive@example.test']]);
        $previous = TestRecordSeeder::create(TenantUser::class, ['is_active' => true]);
        auth('tenant')->setUser($previous);
        auth()->shouldUse('web');
        $job->handle();
        self::assertSame($previous->id, auth('tenant')->id());
        self::assertSame('web', auth()->getDefaultDriver());
        self::assertSame(1, $import->fresh()->successful_rows);
        self::assertSame('positive@example.test', Customer::withoutGlobalScopes()->firstOrFail()->email);
    }

    public function test_another_tenant_or_unpinned_legacy_payload_cannot_process_rows(): void
    {
        [$import, $job] = $this->job([['name' => 'PINNED CSV']]);
        $other = Tenant::create($this->identity('csv-other'));
        tenancy()->initialize($other);
        $this->assertBlocked(fn () => $job->handle());
        tenancy()->initialize($this->context);
        $job->importContext = null;
        $this->assertBlocked(fn () => $job->handle());
        self::assertSame(0, Customer::withoutGlobalScopes()->count());
        self::assertSame(0, $import->fresh()->processed_rows);
    }

    public function test_original_record_scope_is_checked_before_fill_and_denial_rolls_back_the_chunk(): void
    {
        AuthorizationScope::create([
            'user_id' => $this->actor->id,
            'resource_key' => 'customer',
            'scope' => 'branch',
            'branch_id' => 1,
        ]);
        TestRecordSeeder::create(TenantBranch::class, [
            'id' => 2,
            'tenant_id' => $this->context->id,
            'country_id' => 101,
            'state_id' => 4012,
            'city_id' => 1,
        ]);
        $inside = Customer::withoutEvents(fn () => Customer::forceCreate([
            'name' => 'INSIDE',
            'first_name' => 'INSIDE',
            'branch_id' => 1,
            'email' => 'unchanged@example.test',
        ]));
        $outside = Customer::withoutEvents(fn () => Customer::forceCreate([
            'name' => 'OUTSIDE',
            'first_name' => 'OUTSIDE',
            'branch_id' => 2,
            'email' => 'outside@example.test',
        ]));
        [$import, $job] = $this->job([
            [
                'name' => 'INSIDE',
                'email' => 'changed@example.test',
                'branch_id' => 1,
            ],
            [
                'name' => 'OUTSIDE',
                'email' => 'stolen@example.test',
                'branch_id' => 1,
            ],
        ], BroadCustomerImporter::class);
        $previous = TestRecordSeeder::create(TenantUser::class, ['is_active' => true]);
        auth('tenant')->setUser($previous);
        $this->assertBlocked(fn () => $job->handle());
        self::assertSame('unchanged@example.test', $inside->fresh()->email);
        self::assertSame('outside@example.test', $outside->fresh()->email);
        self::assertSame(2, $outside->fresh()->branch_id);
        self::assertSame(0, $import->fresh()->successful_rows);
        self::assertSame(0, $import->fresh()->processed_rows);
        self::assertSame($previous->id, auth('tenant')->id());
    }

    #[DataProvider('importers')]
    public function test_every_importer_rechecks_its_module_and_permission_at_execution(string $importer, string $permission, string $module): void
    {
        $this->grant([$permission]);
        $import = Import::create([
            'file_name' => 'matrix.csv',
            'file_path' => 'imports/matrix.csv',
            'importer' => $importer,
            'total_rows' => 0,
            'user_type' => $this->actor::class,
            'user_id' => $this->actor->id,
        ]);
        $job = unserialize(serialize(new ImportCsv($import, [], [])));
        $this->actor->revokePermissionTo($permission);
        $this->assertBlocked(fn () => $job->handle());
        $this->actor->givePermissionTo($permission);
        $subscription = $this->context->subscriptions()->firstOrFail();
        $enabled = $subscription->modules()->where('module_code', $module)->firstOrFail();
        $subscription->modules()->detach($enabled->id);
        $this->assertBlocked(fn () => $job->handle());
        $subscription->modules()->attach($enabled->id);
        $job->handle();
        self::assertSame(0, $import->fresh()->processed_rows);
        self::assertSame($this->actor->id, auth('tenant')->id());
    }

    #[DataProvider('importers')]
    public function test_every_importer_blocks_existing_record_fill_and_save_after_update_permission_revocation(string $importer, string $permission, string $module): void
    {
        $this->grant([$permission]);
        $model = $this->existingRecord($importer::getModel());
        $key = $model::class === app(InsuranceLineRegistry::class)->policyModel('sme') ? 'sme::policy' : Str::snake(class_basename($model), '::');
        $update = 'update_' . $key;
        $scope = 'view_all_' . $key;
        $this->grant([$scope]);
        Permission::findOrCreate($update, 'tenant');

        if ($this->actor->hasPermissionTo($update)) {
            $this->actor->revokePermissionTo($update);
        }
        $import = Import::create([
            'file_name' => 'existing.csv',
            'file_path' => 'imports/existing.csv',
            'importer' => $importer,
            'total_rows' => 1,
            'user_type' => $this->actor::class,
            'user_id' => $this->actor->id,
        ]);
        $instance = $import->getImporter([], []);
        (new ReflectionProperty(Importer::class, 'record'))->setValue($instance, $model);
        $original = $model->newQueryWithoutScopes()->findOrFail($model->getAttribute('id'))->getRawOriginal();
        $this->assertBlocked(fn () => $instance->fillRecord());
        self::assertSame($original, $model->newQueryWithoutScopes()->findOrFail($model->getAttribute('id'))->getRawOriginal());
        $this->grant([$update]);
        $instance->fillRecord();
        $this->actor->revokePermissionTo($update);
        $field = $model instanceof Attendance ? 'notes' : ($model instanceof OldPolicy ? 'description' : (array_key_exists('remarks', $original) ? 'remarks' : (array_key_exists('name', $original) ? 'name' : 'vehicle_number')));
        $model->setAttribute($field, 'UNAUTHORIZED IMPORT CHANGE');
        $this->assertBlocked(fn () => $instance->saveRecord());
        self::assertSame($original, $model->newQueryWithoutScopes()->findOrFail($model->getAttribute('id'))->getRawOriginal());
    }

    #[DataProvider('scopedImporters')]
    public function test_import_fill_cannot_move_an_out_of_scope_record_into_the_actors_scope(string $importer, string $permission, string $module): void
    {
        $this->grant([$permission]);
        $model = $this->existingRecord($importer::getModel());
        $key = $model::class === app(InsuranceLineRegistry::class)->policyModel('sme') ? 'sme::policy' : Str::snake(class_basename($model), '::');
        $this->grant(['update_' . $key]);

        if ($model instanceof Attendance) {
            $other = TestRecordSeeder::create(TenantUser::class, ['is_active' => true]);
            $employee = Employee::withoutEvents(fn () => Employee::withoutGlobalScopes()
                ->firstOrCreate(['user_id' => $other->id], [
                    'name' => 'Other employee',
                    'employee_code' => 'OTHER-EMP',
                    'employment_status' => 'active',
                ]));
            $model->updateQuietly(['employee_id' => $employee->id]);
            $model->employee_id = Employee::withoutGlobalScopes()->where('user_id', $this->actor->id)->firstOrFail()->id;
            $this->grant(['view_own_attendance']);
        } else {
            TestRecordSeeder::create(TenantBranch::class, [
                'id' => 2,
                'tenant_id' => $this->context->id,
                'country_id' => 101,
                'state_id' => 4012,
                'city_id' => 1,
            ]);
            $model->updateQuietly(['branch_id' => 2]);
            $model->setAttribute('branch_id', 1);
            AuthorizationScope::create([
                'user_id' => $this->actor->id,
                'resource_key' => $key,
                'scope' => 'branch',
                'branch_id' => 1,
            ]);
        }

        if ($this->actor->checkPermissionTo('view_all_' . $key)) {
            $this->actor->revokePermissionTo('view_all_' . $key);
        }
        $import = Import::create([
            'file_name' => 'scope.csv',
            'file_path' => 'imports/scope.csv',
            'importer' => $importer,
            'total_rows' => 1,
            'user_type' => $this->actor::class,
            'user_id' => $this->actor->id,
        ]);
        $instance = $import->getImporter([], []);
        (new ReflectionProperty(Importer::class, 'record'))->setValue($instance, $model);
        $original = $model->newQueryWithoutScopes()->findOrFail($model->getAttribute('id'))->getRawOriginal();
        $this->assertBlocked(fn () => $instance->fillRecord());
        $this->assertBlocked(fn () => $instance->saveRecord());
        self::assertSame($original, $model->newQueryWithoutScopes()->findOrFail($model->getAttribute('id'))->getRawOriginal());
    }

    public function test_validation_failures_keep_valid_rows_and_retry_does_not_duplicate_customers(): void
    {
        [$import, $job] = $this->job([['name' => 'VALID CSV', 'email' => 'valid@example.test'], ['name' => '', 'email' => 'invalid']]);
        $job->handle();
        self::assertSame(1, Customer::count());
        self::assertSame(2, $import->fresh()->processed_rows);
        self::assertSame(1, $import->fresh()->successful_rows);
        self::assertSame(1, $import->failedRows()->count());
        (new ImportCsv($import->fresh(), [['name' => 'VALID CSV', 'email' => 'valid@example.test']], ['name' => 'name', 'email' => 'email']))
            ->handle();
        self::assertSame(1, Customer::count());
    }

    private function existingRecord(string $class): Model
    {
        if ($class === Agent::class) {
            return Agent::withoutEvents(fn () => Agent::forceCreate(['name' => 'GUARD AGENT', 'first_name' => 'GUARD']));
        }

        if (in_array($class, [Customer::class, SubAgent::class], true)) {
            return $class::withoutEvents(fn () => $class::forceCreate([
                'name' => 'GUARD PERSON',
                'first_name' => 'GUARD',
                'branch_id' => 1,
            ]));
        }

        if ($class === OldPolicy::class) {
            return OldPolicy::create(['line_of_business' => 'motor', 'policy_number' => 'GUARD-OLD']);
        }

        if ($class === Vehicle::class) {
            return Vehicle::withoutEvents(fn () => Vehicle::forceCreate(['vehicle_number' => 'GUARD-VEHICLE']));
        }

        if ($class === Attendance::class) {
            $employee = Employee::withoutEvents(fn () => Employee::withoutGlobalScopes()
                ->firstOrCreate(['user_id' => $this->actor->id], [
                    'name' => 'Guard employee',
                    'employee_code' => 'GUARD-EMP',
                    'employment_status' => 'active',
                ]));

            return Attendance::withoutEvents(fn () => Attendance::forceCreate([
                'employee_id' => $employee->id,
                'date' => today(),
                'status' => 'present',
                'source' => 'manual',
            ]));
        }
        $line = app(InsuranceLineRegistry::class)->lineForPolicy($class)->value;
        $type = PolicyType::create([
            'name' => 'Guard type ' . $line,
            'line_of_business' => $line,
            'is_active' => true,
        ]);
        $attributes = [
            'branch_id' => 1,
            'created_by_id' => $this->actor->id,
            'policy_type_id' => $type->id,
            'reference_number' => 'GUARD-' . strtoupper($line),
            'policy_number' => 'GUARD-' . strtoupper($line),
            'flow_type' => 'posp',
            'business_type' => 'new',
            'status' => 'active',
            'issued_date' => today(),
            'start_date' => today(),
            'end_date' => today()->addYear(),
        ];

        if ($line === 'motor') {
            $vehicle = Vehicle::withoutEvents(fn () => Vehicle::forceCreate(['vehicle_number' => 'GUARD-MOTOR']));
            $attributes += ['vehicle_id' => $vehicle->id, 'commission_calculation' => 'on_net'];
        } elseif ($line === 'health') {
            $attributes += [
                'plan_name' => 'Guard health',
                'waiver_of_years' => '1',
                'year_of_renewal' => '2027',
            ];
        } elseif ($line === 'life') {
            $attributes += [
                'plan_name' => 'Guard life',
                'tenure' => 10,
                'first_premium_date' => today(),
                'schedule_of_payment' => 'yearly',
                'premium_paying_term' => '10',
            ];
        }

        return $class::withoutEvents(fn () => $class::forceCreate($attributes));
    }

    private function grant(array $names): void
    {
        foreach ($names as $name) {
            Permission::findOrCreate($name, 'tenant');
        }
        $this->actor->givePermissionTo($names);
    }

    private function job(array $rows, string $importer = CustomerImporter::class): array
    {
        $import = Import::create([
            'file_name' => 'authorization.csv',
            'file_path' => 'imports/authorization.csv',
            'importer' => $importer,
            'total_rows' => count($rows),
            'user_type' => $this->actor::class,
            'user_id' => $this->actor->id,
        ]);
        $columns = [
            'name' => 'name',
            'email' => 'email',
            ...($importer === BroadCustomerImporter::class ? ['branch_id' => 'branch_id'] : []),
        ];

        return [
            $import,
            new ImportCsv($import, $rows, $columns),
        ];
    }

    private function assertBlocked(callable $operation): void
    {
        try {
            $operation();
            self::fail('Queued imports must reject changed access.');
        } catch (AuthorizationException) {
            self::addToAssertionCount(1);
        } catch (HttpException $exception) {
            self::assertSame(403, $exception->getStatusCode());
        }
    }
}

class BroadCustomerImporter extends CustomerImporter
{
    public static function getColumns(): array
    {
        return [
            ...parent::getColumns(),
            ImportColumn::make('branch_id')->numeric(),
        ];
    }

    public function resolveRecord(): ?Customer
    {
        return Customer::withoutGlobalScopes()->where('name', $this->data['name'])->firstOrFail();
    }
}
