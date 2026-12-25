<?php

declare(strict_types=1);

namespace Modules\IAM\Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Modules\IAM\Database\Seeders\UserSeeder;
use Modules\IAM\Models\CentralUser;
use RuntimeException;
use Tests\TestCase;

class CentralAdminSeederTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['activitylog.enabled' => false]);
        self::assertSame(0, Artisan::call('migrate', ['--force' => true]));
        app()->instance('env', 'production');
    }

    public function test_production_seed_requires_a_real_configured_administrator_and_strong_password(): void
    {
        config([
            'iam.initial_admin_email' => null,
            'iam.initial_admin_password' => null,
        ]);

        try {
            (new UserSeeder)->run();
            self::fail('Production must not seed an implicit administrator.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('CENTRAL_ADMIN_EMAIL', $exception->getMessage());
        }
        self::assertSame(0, CentralUser::count());
        config([
            'iam.initial_admin_email' => 'landlord@example.test',
            'iam.initial_admin_password' => 'short',
        ]);

        try {
            (new UserSeeder)->run();
            self::fail('Production must not seed a weak initial password.');
        } catch (RuntimeException $exception) {
            self::assertStringContainsString('CENTRAL_ADMIN_PASSWORD', $exception->getMessage());
        }
        self::assertSame(0, CentralUser::count());
    }

    public function test_production_seed_creates_explicit_grants_without_a_demo_user_or_password_reset(): void
    {
        config([
            'iam.initial_admin_email' => 'Landlord@Example.test',
            'iam.initial_admin_password' => 'Test-only-long-password-42',
        ]);
        (new UserSeeder)->run();
        $user = CentralUser::sole();
        self::assertSame('landlord@example.test', $user->email);
        self::assertTrue(Hash::check('Test-only-long-password-42', $user->password));
        self::assertTrue($user->force_renew_password);
        self::assertTrue($user->hasRole('Super Admin'));
        self::assertTrue($user->can('view_any_tenant'));
        $hash = $user->password;
        config(['iam.initial_admin_password' => null]);
        (new UserSeeder)->run();
        self::assertSame(1, CentralUser::count());
        self::assertSame($hash, $user->fresh()->password);
    }
}
