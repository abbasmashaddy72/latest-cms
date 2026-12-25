<?php

declare(strict_types=1);

namespace Modules\Filament\Tests\Feature;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Modules\Acct\Jobs\GenerateAccountExcelReport;
use Modules\Acct\Models\Account;
use Modules\Base\Tests\Concerns\CommercialFixtures;
use Modules\IAM\Models\TenantUser;
use Modules\InCore\Jobs\GenerateCompanyExcelReport;
use Modules\InCore\Jobs\GenerateCustomerExcelReport;
use Modules\InCore\Jobs\GenerateSubAgentExcelReport;
use Modules\InCore\Models\BrokerCompany;
use Modules\InCore\Models\Customer;
use Modules\InCore\Models\InsuranceCompany;
use Modules\InCore\Models\SubAgent;
use Modules\Tenant\Models\Tenant;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class QueuedReportSerializationTest extends TestCase
{
    use CommercialFixtures;

    public static function reportKinds(): array
    {
        return [
            'account' => [Account::class],
            'broker' => [BrokerCompany::class],
            'insurer' => [InsuranceCompany::class],
            'customer' => [Customer::class],
            'sub-agent' => [SubAgent::class],
        ];
    }

    #[DataProvider('reportKinds')]
    public function test_reports_can_be_unserialized_before_a_tenant_connection_exists(string $entityClass): void
    {
        $entity = $this->withId(new $entityClass, 4);
        $user = $this->withId(new TenantUser, 1);
        $dateRange = '01/10/2026 - 17/10/2026';

        $job = match ($entityClass) {
            Account::class => new GenerateAccountExcelReport($entity, $dateRange, $user),
            BrokerCompany::class, InsuranceCompany::class => new GenerateCompanyExcelReport($entity, null, $dateRange, $user),
            Customer::class => new GenerateCustomerExcelReport($entity, $dateRange, $user),
            SubAgent::class => new GenerateSubAgentExcelReport($entity, $dateRange, $user),
        };
        $serialized = serialize($job);

        self::assertStringNotContainsString('ModelIdentifier', $serialized);
        self::assertStringNotContainsString('"reportUser"', $serialized);
        self::assertStringNotContainsString('"subAgent"', $serialized);
        self::assertStringNotContainsString('"customer"', $serialized);
        self::assertStringNotContainsString('"company"', $serialized);
        self::assertStringNotContainsString('"account"', $serialized);

        // The failing production worker has no configured 'tenant' connection
        // when it calls unserialize(). The report payload must still load.
        if (tenancy()->initialized) {
            tenancy()->end();
        }
        $connections = config('database.connections');
        unset($connections['tenant']);
        config(['database.connections' => $connections]);
        DB::purge('tenant');

        $restored = unserialize($serialized, ['allowed_classes' => true]);

        self::assertInstanceOf($job::class, $restored);
    }

    public function test_tenant_report_keeps_context_and_unserializes_after_tenancy_ends(): void
    {
        // This test intentionally avoids a tenant database bootstrapper: the
        // queue must not need the tenant connection during unserialization.
        config(['tenancy.bootstrappers' => []]);
        $tenant = Tenant::create($this->identity('queued-report-payload'));
        tenancy()->initialize($tenant);

        $job = new GenerateSubAgentExcelReport(
            $this->withId(new SubAgent, 4),
            '01/10/2026 - 17/10/2026',
            $this->withId(new TenantUser, 1),
        );
        self::assertSame((string) $tenant->getTenantKey(), $job->tenantId);
        $serialized = serialize($job);

        tenancy()->end();
        $connections = config('database.connections');
        unset($connections['tenant']);
        config(['database.connections' => $connections]);
        DB::purge('tenant');

        $restored = unserialize($serialized, ['allowed_classes' => true]);

        self::assertInstanceOf(GenerateSubAgentExcelReport::class, $restored);
        self::assertSame((string) $tenant->getTenantKey(), $restored->tenantId);
        self::assertStringNotContainsString('ModelIdentifier', $serialized);
    }

    private function withId(Model $model, int $id): Model
    {
        $model->setRawAttributes(['id' => $id], true);

        return $model;
    }
}
