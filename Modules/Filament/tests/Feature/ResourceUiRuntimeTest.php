<?php

declare(strict_types=1);

namespace Modules\Filament\Tests\Feature;

use Filament\Actions\Testing\TestAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Field;
use Filament\Infolists\Components\Entry;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Livewire\Livewire;
use Mockery;
use Modules\CMS\Filament\Resources\FormSubmissionResource\Pages\ListSubmissions;
use Modules\CMS\Models\FormDefinition;
use Modules\CMS\Models\FormSubmission;
use Modules\IAM\Authorization\RecordScope;
use Modules\IAM\Authorization\ScopeGrantManager;
use Modules\IAM\Models\TenantUser;
use Modules\InCore\Filament\Concerns\BuildsInsuranceTables;
use Modules\InCore\Filament\Resources\PolicyTypeResource\Pages\ManagePolicyTypes;
use Modules\InCore\Models\Agent;
use Modules\InCore\Models\BrokerCompany;
use Modules\InCore\Models\Customer;
use Modules\InCore\Models\IntermediaryCode;
use Modules\InCore\Models\PolicyType;
use Modules\InMotor\Filament\Resources\MotorClaimResource\Pages\ViewMotorClaim;
use Modules\InMotor\Filament\Resources\MotorPolicyResource\Pages\ViewMotorPolicy;
use Modules\InMotor\Models\MotorClaim;
use Modules\InMotor\Models\MotorPolicy;
use Modules\InMotor\Models\Vehicle;
use ReflectionMethod;
use Tests\Support\FilamentRuntimeTestCase;
use Tests\Support\TestRecordSeeder;

class ResourceUiRuntimeTest extends FilamentRuntimeTestCase
{
    public function test_details_modal_is_read_only_responsive_and_record_authorized(): void
    {
        $this->enterPanel('insure360');
        $type = PolicyType::create([
            'name' => 'UI policy type',
            'line_of_business' => 'motor',
            'is_active' => true,
            'description' => 'Read-only details',
        ]);
        $second = PolicyType::create([
            'name' => 'UI second type',
            'line_of_business' => 'motor',
            'is_active' => true,
        ]);
        $otherLine = PolicyType::create([
            'name' => 'UI health type',
            'line_of_business' => 'health',
            'is_active' => true,
        ]);
        $page = Livewire::test(ManagePolicyTypes::class)
            ->loadTable()
            ->searchTable('UI')
            ->filterTable('line_of_business', 'motor')
            ->sortTable('name', 'asc')
            ->assertCanSeeTableRecords([$type, $second], inOrder: true)
            ->assertCanNotSeeTableRecords([$otherLine])
            ->mountAction(TestAction::make('view_details_modal')->table($type))
            ->assertSuccessful()
            ->assertSee('Read-only details');
        self::assertSame('name', array_key_first($page->instance()->getTable()->getColumns()));
        $action = $page->instance()->getMountedAction();
        self::assertFalse($action->isModalSlideOver());
        self::assertSame(Width::TwoExtraLarge, $action->getModalWidth());
        self::assertStringContainsString('Read-only details', $page->instance()->getSchema('mountedActionSchema0')->toHtml());
        self::assertNull($action->getModalSubmitAction());

        foreach ($page->instance()->getSchema('mountedActionSchema0')->getFlatComponents() as $component) {
            self::assertNotInstanceOf(Field::class, $component);
        }
        $actor = auth('tenant')->user();
        $actor->syncRoles([]);
        $actor->syncPermissions(['view_any_policy::type']);
        Livewire::test(ManagePolicyTypes::class)->loadTable()->assertActionHidden(TestAction::make('view_details_modal')->table($type));
        self::assertSame('UI policy type', $type->fresh()->name);
    }

    public function test_policy_infolist_preserves_stored_financials_permissions_and_payment_refresh(): void
    {
        $this->enterPanel('insure360');
        $policy = $this->policy();
        $before = $policy->fresh()->getAttributes();
        $page = Livewire::test(ViewMotorPolicy::class, ['record' => $policy->getRouteKey()])->assertSuccessful()->assertSee('UI-POLICY');
        $entries = $this->entries($page->instance()->getSchema('infolist'));
        self::assertSame('15.25', $entries['agent_commission_amount']->getState());
        self::assertSame('100.00', $entries['final_premium']->getState());
        self::assertSame('₹100.00', $entries['final_premium']->formatState($entries['final_premium']->getState()));
        self::assertTrue($entries['status']->isBadge());
        self::assertSame($before, $policy->fresh()->getAttributes());
        self::assertSame([], $page->get('data'));
        $policy->updateQuietly(['received_premium' => '50.00', 'due_premium' => '50.00']);
        $page->dispatch('policy-payments-updated')->assertSuccessful();
        self::assertSame('50.00', $this->entries($page->instance()->getSchema('infolist'))['received_premium']->getState());
        self::assertSame([], $page->get('data'));
        $actor = auth('tenant')->user();
        $actor->syncRoles([]);
        $actor->syncPermissions(['view_motor::policy', 'view_any_motor::policy']);
        $restricted = Livewire::test(ViewMotorPolicy::class, ['record' => $policy->getRouteKey()])->assertSuccessful();
        $visible = $this->entries($restricted->instance()->getSchema('infolist'), false);
        self::assertArrayNotHasKey('agent_commission_amount', $visible);
        self::assertArrayNotHasKey('profit', $visible);
        self::assertArrayHasKey('final_premium', $visible);
    }

    public function test_claim_infolist_renders_historical_policy_references_and_nullable_amounts(): void
    {
        $this->enterPanel('insure360');
        $policy = $this->policy();
        $claim = MotorClaim::withoutEvents(fn () => MotorClaim::forceCreate([
            'motor_policy_id' => $policy->id,
            'claim_number' => 'UI-CLAIM',
            'reason' => 'UI claim reason',
            'registered_date' => today(),
            'status' => 'pending',
            'driver_name' => 'UI Driver',
            'settled_amount' => null,
        ]));
        $policy->deleteQuietly();
        Livewire::test(ViewMotorClaim::class, ['record' => $claim->getRouteKey()])
            ->assertSuccessful()
            ->assertSee('UI-CLAIM')
            ->assertSee('UI-POLICY')
            ->assertSee('UI Driver');
        self::assertNull($claim->fresh()->settled_amount);
        self::assertTrue($policy->fresh()->trashed());
    }

    public function test_native_submission_details_keep_payload_authorization_and_boolean_labels(): void
    {
        $this->enterPanel('cms');
        $form = FormDefinition::create([
            'name' => 'UI Contact',
            'slug' => 'ui-contact',
            'fields' => [[
                'name' => 'email',
                'label' => 'Email',
                'type' => 'email',
            ]],
            'notification_method' => 'database',
        ]);
        $submission = FormSubmission::create([
            'form_definition_id' => $form->id,
            'payload' => ['email' => 'ui@example.test', 'consent' => false],
            'status' => 'new',
        ]);
        $page = Livewire::test(ListSubmissions::class)
            ->loadTable()
            ->mountAction(TestAction::make('read_modal')->table($submission))
            ->assertActionMounted(TestAction::make('read_modal')->table($submission))
            ->assertSuccessful();
        $entries = $this->entries($page->instance()->getSchema('mountedActionSchema0'));
        self::assertArrayHasKey('payload', $entries);
        self::assertSame(['email' => 'ui@example.test', 'consent' => 'No'], $entries['payload']->getState());
        $modalHtml = $page->instance()->getSchema('mountedActionSchema0')->toHtml();
        self::assertStringContainsString('ui@example.test', $modalHtml);
        self::assertStringContainsString('No', $modalHtml);
        self::assertInstanceOf(ViewAction::class, $page->instance()->getMountedAction());
        self::assertFalse($page->instance()->getMountedAction()->isModalSlideOver());
        self::assertNull($page->instance()->getMountedAction()->getModalSubmitAction());
        auth('web')->user()->syncRoles([]);
        auth('web')->user()->syncPermissions(['view_any_form::submission']);
        Livewire::test(ListSubmissions::class)->loadTable()->assertActionHidden(TestAction::make('read_modal')->table($submission));
        self::assertSame(['email' => 'ui@example.test', 'consent' => false], $submission->fresh()->payload);
    }

    public function test_record_navigation_respects_existing_resource_scope_and_soft_deletes(): void
    {
        $this->enterPanel('insure360');
        $policy = $this->policy();
        $other = TestRecordSeeder::create(TenantUser::class, ['is_active' => true]);
        $foreign = $policy->replicate();
        $foreign->forceFill([
            'policy_number' => 'UI-FOREIGN',
            'reference_number' => 'UI-FOREIGN-REF',
            'created_by_id' => $other->id,
        ]);
        MotorPolicy::withoutEvents(fn () => $foreign->save());
        $archived = $policy->replicate();
        $archived->forceFill([
            'policy_number' => 'UI-ARCHIVED',
            'reference_number' => 'UI-ARCHIVED-REF',
            'deleted_at' => now(),
        ]);
        MotorPolicy::withoutEvents(fn () => $archived->save());
        $allowed = $policy->replicate();
        $allowed->forceFill(['policy_number' => 'UI-ALLOWED', 'reference_number' => 'UI-ALLOWED-REF']);
        MotorPolicy::withoutEvents(fn () => $allowed->save());
        $actor = auth('tenant')->user();
        app(ScopeGrantManager::class)->assign($actor, $actor->id, 'motor::policy', RecordScope::Self);
        $page = Livewire::test(ViewMotorPolicy::class, ['record' => $policy->getRouteKey()])->assertSuccessful();
        $next = (new ReflectionMethod($page->instance(), 'getNextRecord'))->invoke($page->instance());
        self::assertSame($allowed->id, $next?->id);
        $last = Livewire::test(ViewMotorPolicy::class, ['record' => $allowed->getRouteKey()])->assertSuccessful();
        $previous = (new ReflectionMethod($last->instance(), 'getPreviousRecord'))->invoke($last->instance());
        self::assertSame($policy->id, $previous?->id);
        Livewire::test(ViewMotorPolicy::class, ['record' => $foreign->getRouteKey()])->assertNotFound();
    }

    public function test_native_financial_columns_keep_the_existing_combined_commission_metrics(): void
    {
        $this->enterPanel('insure360');
        $policy = $this->policy();
        $livewire = Mockery::mock(HasTable::class);
        $livewire->shouldReceive('getTableRecordKey')->andReturnUsing(fn ($record): string => (string) $record->getKey());
        $table = BuildsInsuranceTables::policy(new Table($livewire), 'Motor');

        foreach (['agent_commission_amount' => '15.25', 'sub_agent_commission_amount' => '7.50'] as $field => $expected) {
            $column = $table->getColumns()[$field]->record($policy);
            self::assertSame($expected, $column->getState());
            self::assertSame('₹' . $expected, $column->formatState($column->getState()));
            self::assertNull($column->getDescriptionBelow());
            self::assertFalse($column->isHtml());
        }
        $policy->commission_calculation = 'on_net';
        $policy->agent_commission_percentage = '10.00';
        $column = $table->getColumns()['agent_commission_amount']->record($policy);
        $column->clearCachedState();
        self::assertSame('10.00', $column->getState());
        self::assertSame('10.00%', $column->getDescriptionBelow());
    }

    /** @return array<string, Entry> */
    private function entries(Schema $schema, bool $withHidden = true): array
    {
        $entries = [];

        foreach ($schema->getFlatComponents(withHidden: $withHidden) as $component) {
            if ($component instanceof Entry) {
                $entries[$component->getName()] = $component;
            }
        }

        return $entries;
    }

    private function policy(): MotorPolicy
    {
        $agent = TestRecordSeeder::create(Agent::class, ['is_active' => true, 'line_of_businesses' => ['motor']]);
        $company = BrokerCompany::create([
            'name' => 'UI Broker',
            'is_active' => true,
            'line_of_businesses' => ['motor'],
        ]);
        $code = IntermediaryCode::withoutEvents(fn () => IntermediaryCode::create([
            'agent_id' => $agent->id,
            'broker_company_id' => $company->id,
            'code' => 'UI-CODE',
            'type' => 'posp',
            'is_active' => true,
        ]));
        $type = PolicyType::create([
            'name' => 'UI Type',
            'line_of_business' => 'motor',
            'is_active' => true,
        ]);
        $customer = TestRecordSeeder::create(Customer::class, ['line_of_businesses' => ['motor']]);
        $vehicle = Vehicle::withoutEvents(fn () => Vehicle::forceCreate(['vehicle_number' => 'UI-VEHICLE']));

        return MotorPolicy::withoutEvents(fn () => MotorPolicy::forceCreate([
            'vehicle_id' => $vehicle->id,
            'policy_type_id' => $type->id,
            'customer_id' => $customer->id,
            'broker_company_id' => $company->id,
            'agent_id' => $agent->id,
            'intermediary_code_id' => $code->id,
            'commission_calculation' => 'on_od_tp',
            'reference_number' => 'UI-REF',
            'policy_number' => 'UI-POLICY',
            'flow_type' => 'posp',
            'business_type' => 'new',
            'status' => 'active',
            'payment_scenario' => 'customer_direct',
            'issued_date' => today(),
            'start_date' => today(),
            'end_date' => today()->addYear(),
            'created_by_id' => auth('tenant')->id(),
            'net_premium' => '100.00',
            'final_premium' => '100.00',
            'received_premium' => '0.00',
            'due_premium' => '100.00',
            'agent_commission_amount' => '10.00',
            'agent_commission_od_tp_amount' => '15.25',
            'sub_agent_commission_amount' => '5.00',
            'sub_agent_commission_od_tp_amount' => '7.50',
        ]));
    }
}
