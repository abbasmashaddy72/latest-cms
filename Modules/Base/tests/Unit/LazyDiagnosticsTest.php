<?php

declare(strict_types=1);

namespace Modules\Base\Tests\Unit;

use Modules\Base\Contracts\DiagnosticSink;
use Modules\Base\Diagnostics\DiagnosticPolicy;
use Modules\Base\Diagnostics\LazyDiagnostics;
use Modules\Base\Diagnostics\Redactor;
use Modules\Base\DTOs\ActorContext;
use Modules\Base\DTOs\ExecutionContext;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class LazyDiagnosticsTest extends TestCase
{
    public function test_disabled_unknown_and_malformed_flags_never_evaluate_payloads(): void
    {
        $sink = $this->sink();
        $evaluated = 0;

        foreach ([
            [],
            ['enabled' => false, 'modules' => ['base' => ['categories' => ['tooling' => null]]]],
            ['enabled' => 'true', 'modules' => ['base' => ['categories' => ['tooling' => null]]]],
            ['enabled' => true, 'modules' => ['base' => ['categories' => ['tooling' => 'true']]]],
            ['enabled' => true, 'modules' => ['other' => ['categories' => ['tooling' => null]]]],
        ] as $configuration) {
            $recorder = new LazyDiagnostics(new DiagnosticPolicy($configuration), $sink, new Redactor);
            self::assertFalse($recorder->record('base', 'tooling', 'fixture', new ExecutionContext, function () use (&$evaluated): array {
                $evaluated++;

                return ['expensive' => true];
            }));
        }
        self::assertSame(0, $evaluated);
        self::assertSame([], $sink->records);
    }

    public function test_required_error_survives_disabled_optional_policy_and_redacts_nested_secrets(): void
    {
        $sink = $this->sink();
        $recorder = new LazyDiagnostics(new DiagnosticPolicy, $sink, new Redactor);
        $recorder->error('base', 'fixture.failed', new ExecutionContext('tenant-a', new ActorContext('actor-a', 'tenant')), [
            'nested' => [
                'api_key' => 'private',
                'email' => 'private@example.test',
                'session_id' => 'opaque-session-credential',
            ],
            'code' => 'fixture',
        ]);
        self::assertSame('error', $sink->records[0]['severity']);
        self::assertSame('tenant-a', $sink->records[0]['record']['tenant_id']);
        self::assertArrayNotHasKey('api_key', $sink->records[0]['record']['details']['nested']);
        self::assertArrayNotHasKey('session_id', $sink->records[0]['record']['details']['nested']);
        self::assertStringNotContainsString('private@example.test', json_encode($sink->records));
    }

    public function test_enabled_producer_is_lazy_and_recorder_failure_does_not_change_the_business_result(): void
    {
        $sink = $this->sink();
        $recorder = new LazyDiagnostics(new DiagnosticPolicy([
            'enabled' => true,
            'modules' => ['base' => ['categories' => ['tooling' => null]]],
        ]), $sink, new Redactor);
        self::assertTrue($recorder->record('base', 'tooling', 'fixture', new ExecutionContext, fn (): array => [
            'rows' => 3,
            'password' => 'private',
        ]));
        self::assertSame(3, $sink->records[0]['record']['details']['rows']);
        self::assertArrayNotHasKey('password', $sink->records[0]['record']['details']);
        self::assertStringNotContainsString('private', json_encode($sink->records));
        $sink->fail = true;
        self::assertFalse($recorder->record('base', 'tooling', 'fixture', new ExecutionContext, fn (): array => []));
        $sink->fail = false;
        self::assertTrue($recorder->record('base', 'tooling', 'fixture', new ExecutionContext, fn (): array => []));
    }

    public function test_module_category_and_event_controls_inherit_null_and_preserve_false(): void
    {
        $policy = new DiagnosticPolicy([
            'enabled' => true,
            'level' => 'debug',
            'aliases' => ['sme' => 'insme'],
            'modules' => ['insme' => [
                'enabled' => null,
                'categories' => [
                    'models' => [
                        'enabled' => null,
                        'created' => false,
                        'updated' => null,
                    ],
                    'services' => ['enabled' => false, 'ledger' => [
                        'enabled' => true,
                        'completed' => null,
                        'failed' => false,
                    ]],
                ],
            ]],
        ]);

        self::assertFalse($policy->enabled('sme', 'models', 'model.created'));
        self::assertTrue($policy->enabled('sme', 'models', 'model.updated'));
        self::assertFalse($policy->enabled('sme', 'services', 'service.called'));
        self::assertTrue($policy->enabled('sme', 'services.ledger', 'ledger.completed'));
        self::assertFalse($policy->enabled('sme', 'services.ledger', 'ledger.failed'));
        self::assertFalse($policy->enabled('sme', 'unconfigured', 'started'));
    }

    public function test_event_log_levels_and_console_transport_are_independent(): void
    {
        $configuration = [
            'enabled' => false,
            'level' => 'warning',
            'console' => ['enabled' => false],
            'modules' => ['base' => ['categories' => [
                'console' => ['enabled' => true, 'level' => 'debug'],
                'tooling' => [
                    'enabled' => true,
                    'level' => null,
                    'events' => ['tool.failed' => ['level' => 'error']],
                ],
            ]]],
        ];
        $policy = new DiagnosticPolicy($configuration);

        self::assertTrue($policy->enabled('base', 'tooling', 'tool.failed'));
        self::assertFalse($policy->accepts('base', 'tooling', 'warning', 'tool.failed'));
        self::assertTrue($policy->accepts('base', 'tooling', 'error', 'tool.failed'));
        self::assertFalse($policy->console('base', 'console.started'));
        $configuration['console']['enabled'] = true;
        self::assertTrue((new DiagnosticPolicy($configuration))->console('base', 'console.started'));
    }

    public function test_expired_temporary_enablement_falls_back_to_deployment_policy_without_payload_work(): void
    {
        $policy = new DiagnosticPolicy([
            'enabled' => true,
            'modules' => ['base' => ['categories' => ['tooling' => null]]],
            'temporary' => ['expires_at' => time() - 1],
            'base_policy' => ['enabled' => false, 'modules' => ['base' => ['categories' => ['tooling' => null]]]],
        ]);
        $recorder = new LazyDiagnostics($policy, $this->sink(), new Redactor);
        $evaluated = false;
        self::assertFalse($recorder->record('base', 'tooling', 'expired', new ExecutionContext, function () use (&$evaluated): array {
            $evaluated = true;

            return [];
        }));
        self::assertFalse($evaluated);
    }

    private function sink(): DiagnosticSinkFixture
    {
        return new DiagnosticSinkFixture;
    }
}

class DiagnosticSinkFixture implements DiagnosticSink
{
    public array $records = [];

    public bool $fail = false;

    public function write(string $severity, array $record): void
    {
        if ($this->fail) {
            throw new RuntimeException('Fixture recorder failure.');
        }
        $this->records[] = compact('severity', 'record');
    }
}
