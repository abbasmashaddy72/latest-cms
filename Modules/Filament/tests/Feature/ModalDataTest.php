<?php

declare(strict_types=1);

namespace Modules\Filament\Tests\Feature;

use Filament\Widgets\Widget;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Modules\Base\Settings\SettingsContext;
use Modules\Base\Settings\SettingsContextResolver;
use Modules\Base\Settings\SettingsScope;
use Modules\Base\Tests\Concerns\CommercialFixtures;
use Modules\Filament\Livewire\KeyValueModal;
use Modules\Filament\Modals\ModalData;
use Modules\IAM\Models\CentralUser;
use Spatie\Permission\Models\Permission;
use Tests\Support\TestRecordSeeder;
use Tests\TestCase;

class ModalDataTest extends TestCase
{
    use CommercialFixtures;

    public function test_tokens_are_bound_to_the_user_tenant_permission_and_expiry(): void
    {
        Permission::create([
            'name' => 'view_modal_test',
            'guard_name' => 'web',
        ]);
        $owner = TestRecordSeeder::create(CentralUser::class, []);
        $other = TestRecordSeeder::create(CentralUser::class, []);
        $owner->givePermissionTo('view_modal_test');
        $other->givePermissionTo('view_modal_test');
        $context = new ModalContextFixture;
        $this->app->instance(SettingsContextResolver::class, $context);
        $this->actingAs($owner);
        $store = app(ModalData::class);
        $token = $store->store('Private balances', ['Client' => '10.20'], ModalWidgetFixture::class);
        Livewire::test(KeyValueModal::class, ['token' => $token])->assertSee('Private balances')->assertSee('10.20');
        $context->tenantId = 'tenant-b';
        Livewire::test(KeyValueModal::class, ['token' => $token])->assertStatus(404);
        $context->tenantId = 'tenant-a';
        $this->actingAs($other);
        Livewire::test(KeyValueModal::class, ['token' => $token])->assertStatus(404);
        $this->actingAs($owner);
        $owner->revokePermissionTo('view_modal_test');
        Livewire::test(KeyValueModal::class, ['token' => $token])->assertStatus(403);
        $owner->givePermissionTo('view_modal_test');
        $this->travel(6)->minutes();
        Livewire::test(KeyValueModal::class, ['token' => $token])->assertStatus(404);
    }

    public function test_client_payloads_cannot_select_executable_code_or_change_locked_state(): void
    {
        Permission::create([
            'name' => 'view_modal_test',
            'guard_name' => 'web',
        ]);
        $user = TestRecordSeeder::create(CentralUser::class, []);
        $user->givePermissionTo('view_modal_test');
        $this->actingAs($user);
        Livewire::test(KeyValueModal::class, ['token' => base64_encode(serialize(['code' => 'invalid']))])->assertStatus(404);
        $token = app(ModalData::class)->store('Safe title', ['Result' => 'safe'], ModalWidgetFixture::class);
        $this->expectException(CannotUpdateLockedPropertyException::class);
        Livewire::test(KeyValueModal::class, ['token' => $token])
            ->set('token', 'forged');
    }
}
class ModalContextFixture implements SettingsContextResolver
{
    public string $tenantId = 'tenant-a';

    public function resolve(SettingsScope $scope): SettingsContext
    {
        return new SettingsContext('sqlite', 'tenant', $this->tenantId);
    }
}
class ModalWidgetFixture extends Widget
{
    public static function canView(): bool
    {
        return auth()->user()
            ?->can('view_modal_test') ?? false;
    }
}
