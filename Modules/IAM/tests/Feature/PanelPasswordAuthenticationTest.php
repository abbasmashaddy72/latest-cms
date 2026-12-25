<?php

declare(strict_types=1);

namespace Modules\IAM\Tests\Feature;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Modules\Filament\Auth\CentralPanelLogin;
use Modules\IAM\Auth\Insure360PanelLogin;
use Modules\IAM\Models\CentralUser;
use Modules\IAM\Models\TenantUser;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Support\FilamentRuntimeTestCase;
use Tests\Support\TestRecordSeeder;

class PanelPasswordAuthenticationTest extends FilamentRuntimeTestCase
{
    #[TestWith(['central', 'web', CentralUser::class, CentralPanelLogin::class])]
    #[TestWith(['insure360', 'tenant', TenantUser::class, Insure360PanelLogin::class])]
    public function test_panel_validates_passwords_and_active_users_in_its_own_guard(string $panel, string $guard, string $model, string $login): void
    {
        $this->enterPanel($panel);
        $this->logOutPanel();
        $password = Str::password(28);
        $user = TestRecordSeeder::create($model, ['password' => $password, 'is_active' => true]);
        $inactive = TestRecordSeeder::create($model, ['password' => $password, 'is_active' => false]);

        foreach ([[$user->email, Str::password(28)], [$inactive->email, $password]] as [$email, $attempt]) {
            Livewire::test($login)->fillForm(['email' => $email, 'password' => $attempt])
                ->call('authenticate')->assertHasErrors(['data.email']);
            $this->assertGuest($guard);
        }

        Livewire::test($login)
            ->fillForm(['email' => $user->email, 'password' => $password])
            ->call('authenticate')
            ->assertHasNoErrors()
            ->assertRedirect();
        $this->assertAuthenticatedAs($user, $guard);
        $this->assertGuest($guard === 'web' ? 'tenant' : 'web');

        Auth::guard($guard)->logout();
        $this->assertGuest($guard);
    }

    public function test_central_login_is_unavailable_on_the_client_domain(): void
    {
        $this->enterPanel('insure360');
        $domain = $this->runtimeTenant->domains()->firstOrFail()->domain;
        tenancy()->end();

        $this->get('http://' . $domain . '/cadmin/login')->assertNotFound();
    }
}
