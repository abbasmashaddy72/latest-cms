<?php

declare(strict_types=1);

namespace Modules\Developer\Tests\Unit;

use Modules\Developer\Services\IssueAnalysisAvailability;
use PHPUnit\Framework\TestCase;

class IssueAnalysisAvailabilityTest extends TestCase
{
    private const READY = [
        'diagnostics_enabled' => true,
        'developer_available' => true,
        'ai_available' => true,
        'analyzer_bound' => true,
        'model_configured' => true,
        'key_configured' => true,
        'automatic_enabled' => true,
    ];

    public function test_ready_configuration_has_no_failure(): void
    {
        self::assertNull(IssueAnalysisAvailability::firstFailure(self::READY));
    }

    public function test_each_blocker_has_a_specific_stable_code(): void
    {
        $cases = [
            'diagnostics_enabled' => 'diagnostics_disabled',
            'developer_available' => 'developer_module_unavailable',
            'ai_available' => 'ai_module_unavailable',
            'analyzer_bound' => 'issue_analyzer_unbound',
            'model_configured' => 'diagnostic_model_missing',
            'key_configured' => 'diagnostic_api_key_missing',
            'automatic_enabled' => 'automatic_analysis_disabled',
        ];

        foreach ($cases as $key => $expected) {
            self::assertSame($expected, IssueAnalysisAvailability::firstFailure([
                ...self::READY,
                $key => false,
            ]));
            self::assertLessThanOrEqual(80, strlen($expected));
        }
    }

    public function test_missing_check_fails_closed(): void
    {
        self::assertSame('diagnostics_disabled', IssueAnalysisAvailability::firstFailure([]));
    }
}
