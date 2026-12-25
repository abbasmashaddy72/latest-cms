<?php

declare(strict_types=1);

namespace Modules\Base\Tests\Unit;

use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Modules\Base\Diagnostics\ModuleLog;
use RuntimeException;
use Tests\TestCase;

class ModuleLogTest extends TestCase
{
    public function test_disabled_global_or_category_suppresses_noncritical_events(): void
    {
        config()->set('diagnostics.enabled', false);
        config()->set('module_logging.categories.imports', true);
        Log::shouldReceive('log')->never();
        ModuleLog::write('incore', 'imports', 'upload_rejected', 'warning');
        config()->set('diagnostics.enabled', true);
        config()->set('module_logging.categories.imports', false);
        ModuleLog::write('incore', 'imports', 'upload_rejected', 'warning');
    }

    public function test_level_filters_lower_severity(): void
    {
        config()->set('diagnostics.enabled', true);
        config()->set('diagnostics.level', 'warning');
        config()->set('module_logging.categories.imports', true);
        Log::shouldReceive('log')->never();
        ModuleLog::write('incore', 'imports', 'batch_accepted', 'info');
    }

    public function test_required_errors_survive_optional_switches_and_reject_untrusted_context(): void
    {
        config()->set('diagnostics.enabled', false);
        config()->set('module_logging.categories.imports', false);
        Log::shouldReceive('log')->once()->withArgs(function ($level, $event, $context): bool {
            return $level === 'error' && $event === 'incore.imports.failed'
                && ($context['module'] ?? null) === 'incore'
                && ($context['category'] ?? null) === 'imports'
                && ($context['event'] ?? null) === 'failed'
                && ! isset($context['password']);
        });
        ModuleLog::write('incore', 'imports', 'failed', 'error', ['password' => 'secret']);
    }

    public function test_info_events_can_be_enabled_with_only_two_global_settings(): void
    {
        config()->set('diagnostics.enabled', true);
        config()->set('diagnostics.level', 'info');
        config()->set('module_logging.categories.imports', true);
        Log::shouldReceive('log')->once()->withArgs(fn ($level, $message, $context): bool => $level === 'info' && $message === 'incore.imports.batch_accepted'
                && ($context['module'] ?? null) === 'incore'
                && ($context['category'] ?? null) === 'imports');
        ModuleLog::write('incore', 'imports', 'batch_accepted', 'info', ['rows' => 3]);
    }

    public function test_required_security_warning_is_recorded_when_optional_diagnostics_are_disabled(): void
    {
        config()->set('diagnostics.enabled', false);
        config()->set('diagnostics.level', 'emergency');
        config()->set('module_logging.categories.security', false);

        Log::shouldReceive('log')->once()->withArgs(
            fn ($level, $message, $context): bool => $level === 'warning'
                && $message === 'security.security.scanner.bypassed'
                && ($context['module'] ?? null) === 'security'
                && ($context['category'] ?? null) === 'security'
                && ($context['feature'] ?? null) === 'security'
                && ($context['operation'] ?? null) === 'scanner.bypassed'
        );

        ModuleLog::required('security', 'security', 'scanner.bypassed', 'warning');
    }

    public function test_caught_exceptions_are_structured_and_do_not_expose_messages(): void
    {
        config()->set('diagnostics.enabled', false);
        $exception = new RuntimeException('sensitive password=do-not-log');

        Log::shouldReceive('log')->once()->withArgs(
            fn ($level, $message, $context): bool => $level === 'error'
                && $message === 'tenant.provisioning.provision_failed'
                && ($context['exception_class'] ?? null) === RuntimeException::class
                && ($context['result'] ?? null) === 'failed'
                && ! str_contains(json_encode($context), 'do-not-log')
        );

        ModuleLog::exception('tenant', 'provisioning', 'provision_failed', $exception);
    }

    public function test_configured_warning_honors_enabled_level_and_category(): void
    {
        config()->set('diagnostics.enabled', true);
        config()->set('diagnostics.level', 'warning');
        config()->set('module_logging.categories.permissions', true);

        Log::shouldReceive('log')->once()->withArgs(
            fn ($level, $message, $context): bool => $level === 'warning'
                && $message === 'iam.permissions.discovery_incomplete'
                && ($context['event'] ?? null) === 'discovery_incomplete'
        );

        ModuleLog::write('iam', 'permissions', 'discovery_incomplete', 'warning');
    }

    public function test_invalid_identifiers_cannot_create_ambiguous_categories(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ModuleLog::write('incore', 'imports\nprivate', 'validation_failed');
    }
}
