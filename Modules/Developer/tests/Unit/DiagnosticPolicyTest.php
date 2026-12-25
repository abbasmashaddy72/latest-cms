<?php

declare(strict_types=1);

namespace Modules\Developer\Tests\Unit;

use Modules\Base\Diagnostics\DiagnosticPolicy;
use Modules\Base\Diagnostics\Redactor;
use PHPUnit\Framework\TestCase;

class DiagnosticPolicyTest extends TestCase
{
    public function test_optional_diagnostics_obey_module_category_and_severity(): void
    {
        $configuration = [
            'enabled' => false,
            'level' => 'warning',
            'categories' => ['services' => ['enabled' => true]],
            'modules' => ['developer' => ['categories' => ['services' => ['enabled' => false]]]],
        ];
        $policy = new DiagnosticPolicy($configuration);
        self::assertFalse($policy->enabled('developer', 'unknown'));
        self::assertFalse($policy->enabled('unknown', 'services'));
        self::assertFalse($policy->enabled('developer', 'services'));
        self::assertFalse($policy->accepts('developer', 'services', 'info'));
        self::assertTrue($policy->accepts('developer', 'services', 'error'));

        $configuration['modules']['developer']['categories']['services']['enabled'] = true;
        self::assertTrue((new DiagnosticPolicy($configuration))->enabled('developer', 'services'));
    }

    public function test_redaction_removes_sensitive_fields_before_diagnostic_persistence(): void
    {
        $input = [
            'module' => 'developer',
            'operation' => 'test.failure',
            'details' => [
                'duration_ms' => 13,
                'password' => 'secret-password-marker',
                'nested' => ['api_key' => 'private-key-marker', 'query_count' => 3],
            ],
        ];
        $encoded = json_encode((new Redactor)->diagnostic($input), JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString('secret-password-marker', $encoded);
        self::assertStringNotContainsString('private-key-marker', $encoded);
        self::assertStringContainsString('duration_ms', $encoded);
        self::assertStringContainsString('query_count', $encoded);
    }
}
