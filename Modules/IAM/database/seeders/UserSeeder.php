<?php

declare(strict_types=1);

namespace Modules\IAM\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Modules\IAM\Models\CentralUser;
use Modules\IAM\Models\TenantUser;
use Modules\IAM\Services\TenantAccessMailService;
use Modules\Tenant\Models\Tenant;
use Modules\Tenant\Permissions\CentralPermissionSynchronizer;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class UserSeeder extends Seeder
{
    private const CENTRAL_SUPER_ADMIN_EMAIL = 'admin@insure360.com';

    private const CENTRAL_LOCAL_ADMIN_EMAIL = 'user@insure360.com';

    public function run(): void
    {
        $registrar = app(PermissionRegistrar::class);
        $registrar->forgetCachedPermissions();

        try {
            if ($this->isTenantContext()) {
                $this->seedTenant();

                return;
            }

            $this->seedCentral();
        } finally {
            $registrar->forgetCachedPermissions();
        }
    }

    private function seedCentral(): void
    {
        $permissions = app(CentralPermissionSynchronizer::class)->sync();

        DB::transaction(function () use ($permissions): void {
            $guard = 'web';

            $superAdminRole = $this->role('Super Admin', $guard);
            $adminRole = $this->role('Admin', $guard);

            $superAdminRole->givePermissionTo($permissions);

            $email = config('iam.initial_admin_email')
                ?: (app()->isProduction() ? null : self::CENTRAL_SUPER_ADMIN_EMAIL);

            if (! $email || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException(
                    'Set CENTRAL_ADMIN_EMAIL to a valid administrator email before initial central seeding.'
                );
            }

            $superAdmin = CentralUser::query()->firstOrNew(['email' => Str::lower(trim($email))]);

            if (! $superAdmin->exists) {
                $password = config('iam.initial_admin_password')
                    ?: (app()->isProduction() ? null : 'password');

                if (
                    ! $password
                    || (
                        app()->isProduction()
                        && (
                            strlen($password) < 16
                            || ! preg_match('/[a-z]/', $password)
                            || ! preg_match('/[A-Z]/', $password)
                            || ! preg_match('/[0-9]/', $password)
                            || ! preg_match('/[^a-zA-Z0-9]/', $password)
                        )
                    )
                ) {
                    throw new RuntimeException(
                        'Set CENTRAL_ADMIN_PASSWORD with at least 16 characters before initial central seeding.'
                    );
                }

                $superAdmin->fill([
                    'name' => 'Super Admin',
                    'password' => Hash::make($password),
                    'is_active' => true,
                    'force_renew_password' => true,
                    'email_verified_at' => now(),
                ]);

                $superAdmin->save();
            }

            $superAdmin->syncRoles([$superAdminRole]);

            if (app()->environment('local')) {
                $admin = CentralUser::query()
                    ->firstOrCreate(
                        ['email' => self::CENTRAL_LOCAL_ADMIN_EMAIL],
                        [
                            'name' => 'Admin',
                            'password' => Hash::make('password'),
                            'is_active' => true,
                            'force_renew_password' => false,
                            'email_verified_at' => now(),
                        ],
                    );

                $admin->syncRoles([$adminRole]);
            }
        }, 3);
    }

    private function seedTenant(): void
    {
        $tenantEmail = $this->tenantCompanyEmail();
        $sendInvitation = false;
        $superAdminId = null;

        DB::transaction(function () use ($tenantEmail, &$sendInvitation, &$superAdminId): void {
            $guard = 'tenant';

            /** @var Tenant|null $tenant */
            $tenant = tenancy()->tenant;

            $superAdminRole = $this->role('Super Admin', $guard);
            $adminRole = $this->role('Admin', $guard);

            $superAdmin = TenantUser::query()->where('email', $tenantEmail)->first();

            if (! $superAdmin) {
                $superAdmin = TenantUser::query()->where('email', self::CENTRAL_SUPER_ADMIN_EMAIL)->first() ?? new TenantUser;

                $sendInvitation = true;
            }

            $superAdmin->fill([
                'name' => filled($tenant?->contact_person_name)
                    ? (string) $tenant->contact_person_name
                    : 'Super Admin',
                'email' => $tenantEmail,
                'is_active' => true,
                'email_verified_at' => $superAdmin->email_verified_at ?? now(),
            ]);

            if (app()->environment('local')) {
                $superAdmin->forceFill([
                    'password' => Hash::make('password'),
                    'force_renew_password' => false,
                ]);
            } elseif ($sendInvitation) {
                $superAdmin->forceFill([
                    'password' => Hash::make(
                        app(TenantAccessMailService::class)->generatePassword()
                    ),
                    'force_renew_password' => true,
                ]);
            }

            $superAdmin->save();
            $superAdmin->syncRoles([$superAdminRole]);

            $superAdminId = $superAdmin->getKey();

            if (app()->environment('local')) {
                $admin = TenantUser::query()
                    ->firstOrCreate(
                        ['email' => self::CENTRAL_LOCAL_ADMIN_EMAIL],
                        [
                            'name' => 'Admin',
                            'password' => Hash::make('password'),
                            'is_active' => true,
                            'force_renew_password' => false,
                            'email_verified_at' => now(),
                        ],
                    );

                $admin->syncRoles([$adminRole]);
            }
        }, 3);

        if (
            $sendInvitation
            && $superAdminId !== null
            && app()->isProduction()
        ) {
            $superAdmin = TenantUser::query()->findOrFail($superAdminId);

            app(TenantAccessMailService::class)->sendCurrentTenantInvitation($superAdmin);
        }
    }

    private function tenantCompanyEmail(): string
    {
        /** @var Tenant|null $tenant */
        $tenant = tenancy()->tenant;
        $email = Str::lower(
            trim((string) $tenant?->company_email)
        );

        if (blank($email) || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException(
                'A valid tenant company email is required to seed the tenant Super Admin user.'
            );
        }

        return $email;
    }

    private function role(string $name, string $guard): Role
    {
        return Role::query()
            ->firstOrCreate([
                'name' => $name,
                'guard_name' => $guard,
            ]);
    }

    private function isTenantContext(): bool
    {
        return function_exists('tenancy') && tenancy()->initialized;
    }
}
