<?php

declare(strict_types=1);

namespace Modules\IAM\Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Modules\Base\Tests\Concerns\CommercialFixtures;
use Modules\IAM\Authorization\ActorBoundary;
use Modules\IAM\Models\CentralUser;
use Modules\Tenant\Http\Middleware\RequireCentralContext;
use Modules\Tenant\Permissions\CentralPermissionSynchronizer;
use Modules\Tenant\Services\ModuleManager;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\TestRecordSeeder;
use Tests\TestCase;

class SystemDashboardAuthorizationTest extends TestCase
{
    use CommercialFixtures;

    public function test_operations_dashboards_require_explicit_grants_instead_of_a_special_email_address(): void
    {
        app(CentralPermissionSynchronizer::class)->sync();
        $user = TestRecordSeeder::create(CentralUser::class, ['email' => 'admin@' . config('tenancy.central_domains')[0]]);
        self::assertFalse(Gate::forUser($user)->allows('viewHorizon'));
        self::assertFalse(Gate::forUser($user)->allows('viewPulse'));
        $user->givePermissionTo('view_horizon');
        self::assertTrue($user->can('view_horizon'));
        self::assertTrue(app(ActorBoundary::class)->allows($user));
        self::assertTrue(app(ModuleManager::class)->isAvailable('developer'));
        self::assertTrue(Gate::has('viewHorizon'));
        self::assertTrue(Gate::forUser($user)->allows('viewHorizon'));
        self::assertFalse(Gate::forUser($user)->allows('viewPulse'));
        $user->givePermissionTo('view_pulse');
        self::assertTrue(Gate::forUser($user)->allows('viewPulse'));
        $user->revokePermissionTo('view_horizon');
        self::assertFalse(Gate::forUser($user)->allows('viewHorizon'));
        $user->update(['is_active' => false]);
        self::assertFalse(Gate::forUser($user)->allows('viewPulse'));
    }

    public function test_system_routes_accept_only_a_configured_central_host(): void
    {
        config(['tenancy.central_domains' => ['platform.example.test']]);
        $middleware = new RequireCentralContext;
        $response = $middleware->handle(Request::create('https://platform.example.test/horizon'), fn () => response('allowed'));
        self::assertSame('allowed', $response->getContent());
        $this->expectException(HttpException::class);
        $middleware->handle(Request::create('https://client.example.test/horizon'), fn () => response('forbidden'));
    }
}
