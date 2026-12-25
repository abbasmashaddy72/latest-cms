<?php

declare(strict_types=1);

namespace Modules\Base\Tests\Unit;

use InvalidArgumentException;
use Modules\Base\Contracts\ActorAuthorizer;
use Modules\Base\Contracts\AuditEmitter;
use Modules\Base\Contracts\ContextProvider;
use Modules\Base\Contracts\ModuleAccess;
use Modules\Base\DTOs\AccessDecision;
use Modules\Base\DTOs\ActorContext;
use Modules\Base\DTOs\AuditRecord;
use Modules\Base\DTOs\ExecutionContext;
use Modules\Base\DTOs\IntegrationResult;
use Modules\Base\Modules\ModuleDefinition;
use Modules\Base\Modules\ModuleRegistry;
use Modules\Base\Support\DenyActorAuthorizer;
use Modules\Base\Support\UnavailableAuditEmitter;
use Modules\Base\Support\UnavailableModuleAccess;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class NeutralContractsTest extends TestCase
{
    public function test_integration_outcomes_reject_raw_provider_messages_as_error_codes(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new IntegrationResult('failed', errorCode: 'Raw provider body containing credentials');
    }

    public function test_consumer_requires_both_availability_and_actor_permission(): void
    {
        $access = new class implements ModuleAccess
        {
            public function decide(string $module, ExecutionContext $context): AccessDecision
            {
                return new AccessDecision($module, $context->tenantId === 'tenant-a' ? 'allowed' : 'denied', 'fixture_scope');
            }
        };
        $authorizer = new class implements ActorAuthorizer
        {
            public function allows(string $ability, ExecutionContext $context): bool
            {
                return $context->actor->id !== null && in_array($ability, $context->actor->permissions, true);
            }
        };
        $consumer = fn (ExecutionContext $context): bool => $access->decide('feature', $context)
            ->allowed() && $authorizer->allows('export_feature', $context);
        self::assertTrue($consumer(new ExecutionContext('tenant-a', new ActorContext('1', 'tenant', ['export_feature']))));
        self::assertFalse($consumer(new ExecutionContext('tenant-a', new ActorContext('2', 'tenant'))));
        self::assertFalse($consumer(new ExecutionContext('tenant-b', new ActorContext('1', 'tenant', ['export_feature']))));
        self::assertFalse($consumer(new ExecutionContext));
    }

    public function test_missing_security_adapters_never_allow_access(): void
    {
        $context = new ExecutionContext;
        $decision = (new UnavailableModuleAccess)->decide('feature', $context);
        self::assertSame('unavailable', $decision->status);
        self::assertFalse($decision->allowed());
        self::assertFalse((new DenyActorAuthorizer)->allows('anything', $context));
        $this->expectException(RuntimeException::class);
        (new UnavailableAuditEmitter)->emit(new AuditRecord('base', 'fixture.created', $context, 'one'));
    }

    public function test_fake_context_is_an_immutable_snapshot_and_fake_audit_keeps_scope(): void
    {
        $provider = new class implements ContextProvider
        {
            public function current(): ExecutionContext
            {
                return new ExecutionContext('tenant-a', new ActorContext('actor-1', 'tenant'), correlationId: 'corr-1');
            }
        };
        $audit = new class implements AuditEmitter
        {
            public array $records = [];

            public function emit(AuditRecord $record): void
            {
                $this->records[$record->identity()] = $record;
            }
        };
        $context = $provider->current();
        $record = new AuditRecord('base', 'fixture.created', $context, 'request-1');
        $audit->emit($record);
        $audit->emit($record);
        $audit->emit(new AuditRecord('base', 'fixture.created', new ExecutionContext('tenant-b'), 'request-1'));
        self::assertCount(2, $audit->records);
        self::assertSame('tenant-a', $context->tenantId);
        self::assertSame('corr-1', $context->toArray()['correlation_id']);
        self::assertSame('central', (new ExecutionContext)->scope());
        self::assertSame('unavailable', (new IntegrationResult('unavailable', errorCode: 'adapter_missing'))->status);
    }

    public function test_canonical_module_definition_serializes_without_compatibility_registry(): void
    {
        $definition = new ModuleDefinition('base', 'Base');
        $restored = unserialize(serialize($definition), ['allowed_classes' => [ModuleDefinition::class]]);
        self::assertInstanceOf(ModuleDefinition::class, $restored);
        self::assertSame('base', $restored->key);
        self::assertInstanceOf(ModuleRegistry::class, new ModuleRegistry);
    }
}
