<?php

declare(strict_types=1);

namespace Modules\Base\Tests\Feature;

use Filament\Forms\Components\Select;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use LogicException;
use Modules\Acct\Models\SubscriptionPayment;
use Modules\Acct\Models\Transaction;
use Modules\AI\Models\AiCreditTransaction;
use Modules\Base\Rules\UniqueEncryptedRule;
use Modules\Base\Support\ModelHelpers;
use Modules\IAM\Models\TenantUser;
use Modules\InCore\Filament\Pages\ProfitLossReport;
use Modules\InCore\Models\Customer;
use Modules\InCore\Models\InsuranceCompany;
use Modules\InCore\Models\PolicyPayment;
use Modules\InCore\Models\PolicyType;
use Modules\InCore\Services\PolicyFinancialReports;
use Modules\InCore\Services\PolicyReportAccess;
use Modules\InHealth\Models\HealthPolicy;
use Modules\InLife\Models\LifePolicy;
use Modules\InMotor\Models\MotorPolicy;
use Modules\InMotor\Models\Vehicle;
use Modules\InSME\Models\SmePolicy;
use Modules\Tenant\Models\Plan;
use Modules\Tenant\Models\Subscription;
use Modules\Tenant\Models\SubscriptionHistory;
use Modules\Tenant\Models\Tenant;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use Spatie\Activitylog\Models\Activity;
use Stancl\Tenancy\Events\TenantDeleted;
use Tests\Support\FilamentRuntimeTestCase;
use Tests\Support\TestRecordSeeder;

class BusinessDataPreservationTest extends FilamentRuntimeTestCase
{
    public static function policies(): array
    {
        return [
            'motor' => [MotorPolicy::class, 'motor'],
            'health' => [HealthPolicy::class, 'health'],
            'life' => [LifePolicy::class, 'life'],
            'sme' => [SmePolicy::class, 'sme'],
        ];
    }

    public function test_all_concrete_soft_deletable_models_match_their_fresh_database_schema(): void
    {
        $this->enterPanel('insure360');
        $checked = [];

        foreach (array_keys(ModelHelpers::getAllModelClasses()) as $class) {
            $reflection = new ReflectionClass($class);

            if ($reflection->isAbstract() || ! $reflection->isSubclassOf(Model::class)
                || ! in_array(SoftDeletes::class, class_uses_recursive($class), true)) {
                continue;
            }

            $model = new $class;
            $schema = $model->getConnection()->getSchemaBuilder();
            $table = $model->getTable();
            $column = $model->getDeletedAtColumn();
            self::assertTrue($schema->hasTable($table), $class . ': missing table ' . $table);
            self::assertTrue($schema->hasColumn($table, $column), $class . ': missing ' . $column);
            self::assertTrue(collect($schema->getColumns($table))->firstWhere('name', $column)['nullable'], $class . ': deleted-at column must be nullable');
            self::assertTrue($model->hasCast($column, ['datetime', 'immutable_datetime']), $class . ': missing deleted-at cast');
            $checked[] = $class;
        }

        self::assertContains(MotorPolicy::class, $checked);
        self::assertContains(HealthPolicy::class, $checked);
        self::assertContains(LifePolicy::class, $checked);
        self::assertContains(SmePolicy::class, $checked);
        self::assertContains(Plan::class, $checked);
    }

    public function test_critical_business_relationships_resolve_archived_parents(): void
    {
        $this->enterPanel('insure360');
        $classes = [
            MotorPolicy::class,
            HealthPolicy::class,
            LifePolicy::class,
            SmePolicy::class,
            Subscription::class,
            SubscriptionHistory::class,
            AiCreditTransaction::class,
            SubscriptionPayment::class,
            Transaction::class,
            PolicyPayment::class,
        ];
        $checked = 0;

        foreach ($classes as $class) {
            $model = new $class;

            foreach ((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                $return = $method->getReturnType();

                if ($method->getNumberOfRequiredParameters() > 0 || ! $return instanceof ReflectionNamedType
                    || ! is_a($return->getName(), BelongsTo::class, true)) {
                    continue;
                }

                $relation = $model->{$method->getName()}();

                if (! in_array(SoftDeletes::class, class_uses_recursive($relation->getRelated()), true)) {
                    continue;
                }

                self::assertContains(SoftDeletingScope::class, $relation->getQuery()->removedScopes(), $class . '::' . $method->getName());
                $checked++;
            }
        }

        self::assertGreaterThan(0, $checked);
    }

    #[DataProvider('policies')]
    public function test_archiving_business_parents_preserves_policies_and_historical_identity(string $class, string $line): void
    {
        $this->enterPanel('insure360');
        $customer = TestRecordSeeder::create(Customer::class, ['line_of_businesses' => [$line]]);
        $company = InsuranceCompany::withoutEvents(fn () => InsuranceCompany::forceCreate([
            'name' => 'Preserved insurer',
            'is_active' => true,
            'line_of_businesses' => [$line],
        ]));
        $type = PolicyType::create([
            'name' => 'Preserved type',
            'line_of_business' => $line,
            'is_active' => true,
        ]);
        $extra = match ($line) {
            'motor' => [
                'vehicle_id' => Vehicle::withoutEvents(fn () => Vehicle::forceCreate(['vehicle_number' => 'PRESERVATION-TEST']))->id,
                'commission_calculation' => 'on_net',
            ],
            'health' => [
                'plan_name' => 'Preserved plan',
                'waiver_of_years' => '0',
                'year_of_renewal' => '1',
            ],
            'life' => [
                'plan_name' => 'Preserved plan',
                'tenure' => 10,
                'first_premium_date' => today(),
                'schedule_of_payment' => 'yearly',
                'premium_paying_term' => '10',
            ],
            default => [],
        };
        $policy = $class::withoutEvents(fn () => $class::forceCreate([
            ...$extra,
            'customer_id' => $customer->id,
            'insurance_company_id' => $company->id,
            'policy_type_id' => $type->id,
            'reference_number' => 'PRESERVED-REFERENCE',
            'policy_number' => 'PRESERVED-POLICY',
            'flow_type' => 'posp',
            'business_type' => 'new',
            'status' => 'active',
            'payment_scenario' => 'customer_direct',
            'created_by_id' => auth('tenant')->id(),
            'issued_date' => today(),
            'start_date' => today(),
            'end_date' => today()->addYear(),
            'net_premium' => '100.00',
            'final_premium' => '118.00',
        ]));

        $customer->delete();
        $company->delete();
        $type->delete();

        $this->assertNotSoftDeleted($policy);
        $historical = $class::with(['customer', 'insuranceCompany', 'policyType'])->findOrFail($policy->id);
        self::assertTrue($historical->customer->is($customer));
        self::assertTrue($historical->insuranceCompany->is($company));
        self::assertTrue($historical->policyType->is($type));
        self::assertSame(118.0, (float) $historical->getRawOriginal('final_premium'));
        self::assertNull(Customer::find($customer->id));
        $errors = [];
        (new UniqueEncryptedRule(Customer::class, 'email'))->validate('email', $customer->email, function (string $message) use (&$errors): void {
            $errors[] = $message;
        });
        self::assertCount(1, $errors);

        $createSelect = Select::make('customer_id')
            ->relationship('customer', 'name')
            ->preload();
        Schema::make()->model($class)->components([$createSelect])->getComponents();
        self::assertArrayNotHasKey($customer->id, $createSelect->getOptions());
        $filterSelect = Select::make('customer_id')
            ->relationship('customer', 'name')
            ->preload();
        Schema::make()->model($class)->statePath('tableFilters')->components([$filterSelect])->getComponents();
        self::assertArrayHasKey($customer->id, $filterSelect->getOptions());
        $editSelect = Select::make('customer_id')
            ->relationship('customer', 'name')
            ->preload();
        Schema::make()->model($policy)->components([$editSelect])->getComponents();
        self::assertArrayHasKey($customer->id, $editSelect->getOptions());
        $unprivileged = TestRecordSeeder::create(TenantUser::class, ['is_active' => true]);
        self::assertFalse(Gate::forUser($unprivileged)->allows('restore', $customer));
        self::assertFalse(Gate::forUser($unprivileged)->allows('delete', $customer));

        try {
            $company->getConnection()
                ->table('insurance_companies')
                ->where('id', $company->id)
                ->delete();
            self::fail('Direct SQL deleted a referenced insurer.');
        } catch (QueryException) {
            $this->assertSoftDeleted($company);
            $this->assertModelExists($policy);
        }

        $customer->restore();
        $company->restore();
        $type->restore();
        self::assertSame($customer->id, $policy->fresh()->customer_id);
        self::assertSame(1, Customer::whereKey($customer->id)->count());
        $policy->delete();
        $row = app(PolicyFinancialReports::class)
            ->rows([
                'line' => $line,
                'report_type' => 'tds',
                'dateRange' => [today()->subDay()->toDateString(), today()->addDay()->toDateString()],
            ])->sole();
        self::assertSame('118.00', $row->final_premium);
        self::assertTrue($row->policy->is($policy));
        self::assertSame(1, app(PolicyReportAccess::class)->query($customer, $line . 'Policies', today()->subDay(), today()->addDay())->count());
        $profitReport = new ProfitLossReport;
        $profitReport->filters = ['dateRange' => [today()->subDay()->toDateString(), today()->addDay()->toDateString()]];
        $profitReport->generateReport();
        self::assertSame(1, $profitReport->totals[$line]['direct']['policy_count']);
    }

    public function test_archived_subscription_plan_keeps_subscriptions_and_modules_and_rejects_sql_deletion(): void
    {
        $this->enterPanel('insure360');
        $subscription = tenant()
            ->subscriptions()
            ->with('modules')
            ->firstOrFail();
        $plan = $subscription->plan;
        $modules = $subscription->modules->modelKeys();

        $plan->delete();

        $this->assertNotSoftDeleted($subscription);
        self::assertTrue($subscription->fresh()->plan->is($plan));
        self::assertSame($modules, $subscription->fresh()->modules->modelKeys());
        self::assertNull(Plan::find($plan->id));

        try {
            $plan->getConnection()
                ->table('plans')
                ->where('id', $plan->id)
                ->delete();
            self::fail('Direct SQL deleted a subscribed plan.');
        } catch (QueryException) {
            $this->assertSoftDeleted($plan);
        }
        $plan->restore();
        self::assertTrue($subscription->fresh()->plan->is($plan));
    }

    public function test_tenants_cannot_be_deleted_by_model_or_bulk_operations_and_no_database_deletion_event_is_emitted(): void
    {
        $this->enterPanel('insure360');
        $tenant = tenant();
        Event::fake([TenantDeleted::class]);

        foreach ([
            fn () => $tenant->delete(),
            fn () => $tenant->deleteQuietly(),
            fn () => Tenant::whereKey($tenant->id)->delete(),
        ] as $delete) {
            try {
                $delete();
                self::fail('Tenant deletion was accepted.');
            } catch (LogicException) {
                $this->assertModelExists($tenant);
            }
        }
        Event::assertNotDispatched(TenantDeleted::class);
        self::assertTrue($tenant->fresh()->is_active);
    }

    public function test_routine_runtime_cleanup_retains_old_mandatory_audit_history(): void
    {
        $this->enterPanel('insure360');
        $audit = Activity::create([
            'log_name' => 'mandatory_audit',
            'description' => 'Preservation audit',
            'idempotency_key' => 'preservation-test',
            'created_at' => now()->subYear(),
            'updated_at' => now()->subYear(),
        ]);

        self::assertSame(0, Artisan::call('app:cleanup', ['--tenants' => [tenant('id')]]));

        $this->assertModelExists($audit);
    }
}
