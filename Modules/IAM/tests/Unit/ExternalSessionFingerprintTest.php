<?php

declare(strict_types=1);

namespace Modules\IAM\Tests\Unit;

use Illuminate\Http\Request;
use Illuminate\Session\ArraySessionHandler;
use Illuminate\Session\Store;
use Modules\IAM\Auth\IndexedEloquentUserProvider;
use Modules\IAM\Services\ExternalAccountSessions;
use Modules\InCore\Models\Customer;
use Modules\InCore\Models\SubAgent;
use Tests\TestCase;

class ExternalSessionFingerprintTest extends TestCase
{
    public function test_external_credentials_never_query_the_central_database_without_tenant_context(): void
    {
        self::assertFalse(tenancy()->initialized);

        foreach ([Customer::class, SubAgent::class] as $model) {
            $provider = new IndexedEloquentUserProvider(app('hash'), $model);
            self::assertNull($provider->retrieveById(1));
            self::assertNull($provider->retrieveByToken(1, 'invalid-token'));
            self::assertNull($provider->retrieveByCredentials(['email' => 'fixture@example.invalid', 'password' => 'invalid']));
        }
    }

    public function test_an_unstamped_session_is_denied_without_resolving_an_account(): void
    {
        $request = Request::create('/customer');
        $request->setLaravelSession(new Store('phase12-session', new ArraySessionHandler(60)));
        self::assertFalse(app(ExternalAccountSessions::class)->valid($request, 'customer', new Customer));
    }
}
