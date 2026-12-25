<?php

declare(strict_types=1);

namespace Modules\Developer\Tests\Feature;

use Filament\Facades\Filament;
use Filament\Tables\Contracts\HasTable;
use Modules\Developer\Filament\Central\Pages\ComplianceFindings;
use Modules\Developer\Filament\Exports\ComplianceFindingExporter;
use Modules\Developer\Models\ComplianceFinding;
use Modules\Developer\Policies\ComplianceFindingPolicy;
use Tests\TestCase;

class ComplianceFindingsPageContractTest extends TestCase
{
    public function test_findings_use_a_page_and_retain_a_model_view_policy(): void
    {
        self::assertTrue(is_subclass_of(ComplianceFindings::class, HasTable::class));
        self::assertSame('compliance-findings', ComplianceFindings::getSlug());
        self::assertSame('filament.central.pages.compliance-findings', ComplianceFindings::getRouteName(Filament::getPanel('central')));
        self::assertTrue(method_exists(ComplianceFindingPolicy::class, 'view'));
        self::assertTrue(method_exists(ComplianceFindingPolicy::class, 'viewAny'));
        self::assertFalse(method_exists(ComplianceFindingPolicy::class, 'delete'));
        self::assertSame(ComplianceFinding::class, ComplianceFindingExporter::getModel());
    }

    public function test_manifest_registers_findings_as_central_page_without_new_crud_permissions(): void
    {
        $manifest = json_decode(file_get_contents(module_path('Developer', 'module.json')), true, 512, JSON_THROW_ON_ERROR);
        $page = collect($manifest['surfaces']['pages'])->firstWhere('key', 'developer_findings');
        self::assertSame(ComplianceFindings::class, $page['class']);
        self::assertSame(['central'], $page['panels']);
        self::assertSame(['view_architecture_compliance'], $page['permissions']['requires']);
        self::assertNull(collect($manifest['surfaces']['resources'])->firstWhere('key', 'developer_findings'));
    }
}
