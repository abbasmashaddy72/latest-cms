<?php

declare(strict_types=1);

namespace Modules\Base\Tests\Unit;

use Modules\Base\Contracts\ContextProvider;
use Modules\Base\Database\SeederExecution;
use Modules\Base\DTOs\ExecutionContext;
use RuntimeException;
use Tests\TestCase;

class SeederExecutionTest extends TestCase
{
    public function test_nested_scopes_are_connection_specific_and_restore_after_exception(): void
    {
        $scope = app(SeederExecution::class);
        self::assertFalse($scope->activeFor('sqlite'));
        $result = $scope->run('sqlite', function () use ($scope): string {
            self::assertTrue($scope->activeFor('sqlite'));
            self::assertFalse($scope->activeFor('tenant'));

            try {
                $scope->run('tenant', function () use ($scope): void {
                    self::assertTrue($scope->activeFor('tenant'));
                    self::assertFalse($scope->activeFor('sqlite'));

                    throw new RuntimeException('Bounded seeder fixture failure');
                });
            } catch (RuntimeException) {
                self::assertTrue($scope->activeFor('sqlite'));
                self::assertFalse($scope->activeFor('tenant'));
            }

            return 'completed';
        });
        self::assertSame('completed', $result);
        self::assertFalse($scope->activeFor('sqlite'));
    }

    public function test_a_changed_tenant_context_cannot_reuse_a_seeding_scope(): void
    {
        $provider = new class implements ContextProvider
        {
            public string $tenantId = 'A';

            public function current(): ExecutionContext
            {
                return new ExecutionContext(tenantId: $this->tenantId);
            }
        };
        $this->app->instance(ContextProvider::class, $provider);
        $scope = app(SeederExecution::class);
        $scope->run('tenant', function () use ($scope, $provider): void {
            self::assertTrue($scope->activeFor('tenant'));
            $provider->tenantId = 'B';
            self::assertFalse($scope->activeFor('tenant'));
            $provider->tenantId = 'A';
            self::assertTrue($scope->activeFor('tenant'));
        });
        self::assertFalse($scope->activeFor('tenant'));
    }
}
