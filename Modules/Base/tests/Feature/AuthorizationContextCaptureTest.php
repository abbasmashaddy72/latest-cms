<?php

declare(strict_types=1);

namespace Modules\Base\Tests\Feature;

use LogicException;
use Modules\Base\Contracts\ContextProvider;
use Modules\Base\Contracts\TenantIdentifier;
use Modules\Base\DTOs\ExecutionContext;
use Modules\Base\Models\BaseAuthModel;
use Tests\TestCase;

class AuthorizationContextCaptureTest extends TestCase
{
    public function test_auth_identity_capture_does_not_resolve_authentication_again(): void
    {
        app()->instance(ContextProvider::class, new class implements ContextProvider
        {
            public function current(): ExecutionContext
            {
                throw new LogicException('Resolving the guard from an auth model retrieval would recurse.');
            }
        });
        app()->instance(TenantIdentifier::class, new class implements TenantIdentifier
        {
            public function id(): string
            {
                return 'tenant-test';
            }
        });
        $actor = new class extends BaseAuthModel
        {
            public function retrieveForFixture(): void
            {
                $this->fireModelEvent('retrieved', false);
            }
        };
        $actor->retrieveForFixture();
        self::assertSame('tenant-test', $actor->authorizationContextId());
    }
}
