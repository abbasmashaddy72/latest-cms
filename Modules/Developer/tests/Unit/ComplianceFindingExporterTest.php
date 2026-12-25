<?php

declare(strict_types=1);

namespace Modules\Developer\Tests\Unit;

use Modules\Developer\Filament\Exports\ComplianceFindingExporter;
use Modules\Developer\Models\ComplianceFinding;
use PHPUnit\Framework\TestCase;

class ComplianceFindingExporterTest extends TestCase
{
    public function test_exporter_targets_the_central_finding_model(): void
    {
        self::assertSame(ComplianceFinding::class, ComplianceFindingExporter::getModel());
    }

    public function test_formula_like_cells_are_not_exported_as_executable_spreadsheet_formulas(): void
    {
        self::assertSame("' =HYPERLINK(\"https://example.test\")", ComplianceFindingExporter::safeCell(' =HYPERLINK("https://example.test")'));
        self::assertSame("'-1+2", ComplianceFindingExporter::safeCell('-1+2'));
        self::assertSame('Normal finding', ComplianceFindingExporter::safeCell('Normal finding'));
    }
}
