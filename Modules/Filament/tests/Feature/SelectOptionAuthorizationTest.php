<?php

declare(strict_types=1);

namespace Modules\Filament\Tests\Feature;

use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\Select;
use Livewire\Livewire;
use Modules\IAM\Authorization\ShieldResourcePermission;
use Modules\InCore\Enums\LineOfBusinessEnum;
use Modules\InCore\Filament\Central\Resources\BrokerCompanyResource;
use Modules\InCore\Models\Customer;
use Modules\InMotor\Filament\Central\Resources\VehicleModelResource;
use Modules\InMotor\Filament\Central\Resources\VehicleModelResource\Pages\ManageVehicleModels;
use Modules\InMotor\Filament\Resources\MotorPolicyResource\Pages\CreateMotorPolicy;
use Modules\InMotor\Filament\Resources\VehicleResource\Pages\CreateVehicle;
use Modules\InMotor\Models\Central\VehicleMake;
use Modules\InMotor\Models\Central\VehicleModel;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\FilamentRuntimeTestCase;
use Tests\Support\TestRecordSeeder;

class SelectOptionAuthorizationTest extends FilamentRuntimeTestCase
{
    public static function vehicleForms(): iterable
    {
        yield 'vehicle' => [CreateVehicle::class, 'customer_id', ['view_any_vehicle', 'create_vehicle']];
        yield 'policy vehicle section' => [CreateMotorPolicy::class, 'customer_id', ['view_any_motor::policy', 'create_motor::policy']];
    }

    public static function nestedCustomerActions(): iterable
    {
        yield 'create' => ['createOption', 'create_customer'];
        yield 'edit' => ['editOption', 'update_customer'];
    }

    public function test_line_of_business_select_all_selects_only_available_enabled_options(): void
    {
        $this->enterPanel('central');
        $page = BrokerCompanyResource::getPages()['index']->getPage();
        $component = Livewire::test($page)->mountAction('create');
        $livewire = $component->instance();
        $schema = $livewire->{$livewire->getMountedActionSchemaName()};
        $select = $schema->getComponent(fn ($field): bool => $field instanceof Select && $field->getName() === 'line_of_businesses');
        self::assertInstanceOf(Select::class, $select);
        $available = array_keys(LineOfBusinessEnum::availableLabels());
        $disabled = $available[0];
        $select->disableOptionWhen(fn (string $value): bool => $value === $disabled);
        $actions = $select->getHintActions();
        self::assertCount(1, $actions);
        $action = array_values($actions)[0];
        $action->call();

        self::assertSame(array_values(array_diff($available, [$disabled])), $select->getState());
    }

    #[DataProvider('vehicleForms')]
    public function test_tenant_parent_permissions_cannot_create_customer_records(string $page, string $field, array $permissions): void
    {
        $this->enterPanel('insure360');
        $actor = auth('tenant')->user();
        $actor->syncRoles([]);
        $actor->syncPermissions($permissions);
        $component = Livewire::test($page);
        $component->assertActionHidden(TestAction::make('createOption')->schemaComponent($field))
            ->call('mountAction', 'createOption', [], ['schemaComponent' => 'form.' . $field])
            ->assertActionNotMounted();
    }

    public function test_central_nested_make_creation_validates_selects_and_requires_its_own_permission(): void
    {
        $this->enterPanel('central');
        $parent = TestAction::make('create');
        $nested = TestAction::make('createOption')->schemaComponent('vehicle_make_id');
        $component = Livewire::test(ManageVehicleModels::class)->mountAction($parent);
        $component->mountAction($nested)->fillForm(['name' => ''])->callMountedAction()->assertHasFormErrors(['name' => 'required']);
        $component->fillForm(['name' => 'Nested Central Make'])->callMountedAction()->assertHasNoFormErrors();
        $make = VehicleMake::query()->where('name', 'Nested Central Make')->firstOrFail();
        $component->assertSchemaStateSet(['vehicle_make_id' => $make->id]);
        $component->fillForm([
            'name' => 'Central Model Metadata',
            'fuel_types' => ['Petrol', 'CNG'],
            'segment' => 'Hatchback',
            'motor_type' => 'Private Car',
            'capacity' => '1000 - 1500 CC',
        ])
            ->callMountedAction()->assertHasNoFormErrors();
        $model = VehicleModel::query()->where('name', 'Central Model Metadata')->firstOrFail();
        self::assertSame(['Petrol', 'CNG'], $model->fuel_types);
        self::assertSame('Hatchback', $model->segment);
        Livewire::test(ManageVehicleModels::class)->mountAction(TestAction::make('edit')->table($model))
            ->assertSchemaStateSet(['fuel_types' => ['Petrol', 'CNG'], 'capacity' => '1000 - 1500 CC'])
            ->fillForm(['segment' => 'Updated Segment', 'fuel_types' => ['Electric']])
            ->callMountedAction()->assertHasNoFormErrors();
        self::assertSame('Updated Segment', $model->fresh()->segment);
        self::assertSame(['Electric'], $model->fresh()->fuel_types);

        $actor = auth('web')->user();
        $actor->syncRoles([]);
        $resource = VehicleModelResource::class;
        $actor->syncPermissions([ShieldResourcePermission::name($resource, 'view_any'), ShieldResourcePermission::name($resource, 'create')]);
        Livewire::test(ManageVehicleModels::class)->mountAction($parent)
            ->assertActionHidden($nested)
            ->call('mountAction', 'createOption', [], ['schemaComponent' => 'mountedActionSchema0.vehicle_make_id']);
        self::assertSame(1, VehicleMake::query()->where('name', 'Nested Central Make')->count());
    }

    #[DataProvider('nestedCustomerActions')]
    public function test_nested_customer_actions_recheck_permission_after_the_modal_is_opened(string $name, string $permission): void
    {
        $this->enterPanel('insure360');
        $customer = TestRecordSeeder::create(Customer::class, ['first_name' => 'Protected Mounted Customer', 'is_active' => true]);
        $actor = auth('tenant')->user();
        $permissions = [
            'view_any_vehicle',
            'create_vehicle',
            'view_any_customer',
            'view_customer',
            'create_customer',
            'update_customer',
        ];
        $actor->syncRoles([]);
        $actor->syncPermissions($permissions);
        $count = Customer::query()->count();
        $page = Livewire::test(CreateVehicle::class)->fillForm(['customer_id' => $customer->id])
            ->mountAction(TestAction::make($name)->schemaComponent('customer_id'))
            ->fillForm([
                'first_name' => 'Revoked Mounted Customer',
                'customer_type' => 'individual',
                'line_of_businesses' => ['motor'],
            ]);
        $actor->revokePermissionTo($permission);
        $page->call('callMountedAction');
        self::assertSame($count, Customer::query()->count());
        self::assertSame('Protected Mounted Customer', $customer->fresh()->first_name);
        self::assertFalse(Customer::query()->where('first_name', 'Revoked Mounted Customer')->exists());
    }
}
