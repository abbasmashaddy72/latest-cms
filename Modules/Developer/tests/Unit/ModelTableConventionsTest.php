<?php

declare(strict_types=1);

namespace Modules\Developer\Tests\Unit;

use Illuminate\Database\Eloquent\Model;
use Modules\API\Models\Credential;
use Modules\API\Models\UsageLog;
use Modules\Base\Models\SettingAsset;
use Modules\CMS\Models\ContentVersion;
use Modules\CMS\Models\Hero;
use Modules\Comms\Models\Campaign;
use Modules\Comms\Models\CampaignRecipient;
use Modules\Comms\Models\Delivery;
use Modules\Comms\Models\DeliveryLog;
use Modules\Comms\Models\NotificationDeliveryLog;
use Modules\Comms\Models\Template;
use Modules\Developer\Models\ArchitectureScanRequest;
use Modules\Developer\Models\ComplianceFinding;
use Modules\Developer\Models\ComplianceRun;
use Modules\Developer\Models\Deployment;
use Modules\Developer\Models\Issue;
use Modules\Filament\Models\DashboardGlobalLayout;
use Modules\HRM\Models\Compensation;
use Modules\IAM\Models\CentralUser;
use Modules\IAM\Models\TenantUser;
use Modules\InCore\Models\FinancialReportRow;
use Modules\InSME\Models\SmePolicy;
use Modules\Security\Models\ImpersonationSession;
use Modules\Tenant\Models\WorkbookImport;
use Modules\Tenant\Models\WorkbookImportRow;
use ReflectionClass;
use Tests\TestCase;

class ModelTableConventionsTest extends TestCase
{
    public function test_model_tables_match_the_fresh_install_contract(): void
    {
        /** @var array<class-string<Model>, string> $mappings */
        $mappings = [
            Credential::class => 'credentials',
            UsageLog::class => 'usage_logs',
            Deployment::class => 'deployments',
            FinancialReportRow::class => 'financial_report_rows',
            WorkbookImport::class => 'workbook_imports',
            WorkbookImportRow::class => 'workbook_import_rows',
            SettingAsset::class => 'setting_assets',
            ContentVersion::class => 'content_versions',
            Campaign::class => 'campaigns',
            CampaignRecipient::class => 'campaign_recipients',
            Delivery::class => 'deliveries',
            DeliveryLog::class => 'delivery_logs',
            NotificationDeliveryLog::class => 'notification_delivery_logs',
            Template::class => 'templates',
            ArchitectureScanRequest::class => 'architecture_scan_requests',
            ComplianceFinding::class => 'compliance_findings',
            ComplianceRun::class => 'compliance_runs',
            Issue::class => 'issues',
            ImpersonationSession::class => 'impersonation_sessions',
            SmePolicy::class => 'sme_policies',
            Hero::class => 'heroes',
            DashboardGlobalLayout::class => 'dashboard_global_layouts',
            Compensation::class => 'compensation',
            // Descriptive root actors share users schemas on separate connections.
            CentralUser::class => 'users',
            TenantUser::class => 'users',
        ];

        foreach ($mappings as $model => $expected) {
            self::assertSame($expected, (new $model)->getTable(), $model);
        }
    }

    public function test_descriptive_actor_models_stay_in_the_iam_model_root(): void
    {
        foreach ([CentralUser::class, TenantUser::class] as $class) {
            self::assertSame(module_path('IAM', 'app/Models/' . class_basename($class) . '.php'), (new ReflectionClass($class))->getFileName());
        }
        self::assertFalse(class_exists('Modules\\IAM\\Models\\Central\\User'));
        self::assertFalse(class_exists('Modules\\IAM\\Models\\Tenant\\User'));
    }
}
