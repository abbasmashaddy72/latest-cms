<?php

declare(strict_types=1);

namespace Modules\Filament\Tests\Feature;

use BackedEnum;
use Filament\Forms\Components\Field;
use Filament\Pages\Dashboard;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Mockery;
use Modules\Acct\Enums\TransactionStatusEnum;
use Modules\Acct\Enums\TransactionTypeEnum;
use Modules\Acct\Filament\Resources\TransactionResource;
use Modules\CMS\Enums\BackgroundTypeEnum;
use Modules\CMS\Enums\HeroTypeEnum;
use Modules\CMS\Filament\Components\Forms\HeroSectionForm;
use Modules\CMS\Filament\Components\Forms\SectionBuilderForm;
use Modules\Comms\Enums\AudienceEnum;
use Modules\Comms\Enums\FrequencyEnum;
use Modules\Comms\Enums\TriggerTypeEnum;
use Modules\Comms\Filament\Resources\CampaignResource;
use Modules\CRM\Enums\LeadBusinessTypeEnum;
use Modules\CRM\Enums\LeadPartyTypeEnum;
use Modules\CRM\Filament\Actions\CreateLeadResponseAction;
use Modules\CRM\Filament\Actions\EditLeadResponseAction;
use Modules\CRM\Filament\Resources\LeadResource;
use Modules\CRM\Services\LeadSettingsService;
use Modules\HRM\Enums\EmploymentStatusEnum;
use Modules\HRM\Services\HRMDashboardService;
use Modules\HRM\Traits\HRMDashboardFilters;
use Modules\InCore\Enums\FollowUpReminderEnum;
use Modules\InCore\Enums\PolicyPaymentKind;
use Modules\InCore\Enums\PolicyPaymentScenarioEnum;
use Modules\InCore\Filament\Actions\CreateRenewalResponseAction;
use Modules\InCore\Filament\Concerns\BuildsInsuranceForms;
use Modules\InCore\Filament\RelationManagers\PolicyPaymentsRelationManager;
use Modules\InCore\Services\AccountingAvailability;
use Modules\InMotor\Models\MotorPolicy;
use Modules\Portal\Filament\Concerns\BuildsPortalForms;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use ReflectionProperty;
use Tests\TestCase;

class EnumFormStateCompatibilityTest extends TestCase
{
    public static function fieldCases(): array
    {
        return [
            'existing customer selector' => [
                'lead',
                'lead_for_customer_id',
                'isVisible',
                ['lead_for_type' => LeadPartyTypeEnum::Customer, 'business_type' => LeadBusinessTypeEnum::Existing],
                true,
            ],
            'other party hides customer selector' => [
                'lead',
                'lead_for_customer_id',
                'isVisible',
                ['lead_for_type' => LeadPartyTypeEnum::Agent, 'business_type' => LeadBusinessTypeEnum::Existing],
                false,
            ],
            'hero video URL' => ['hero', 'video_url', 'isHidden', ['type' => HeroTypeEnum::ImageWithVideo], false],
            'image hero hides video URL' => ['hero', 'video_url', 'isHidden', ['type' => HeroTypeEnum::Image], true],
            'section background color' => ['sections', 'background_color', 'isVisible', ['background_type' => BackgroundTypeEnum::Color], true],
            'response custom reminder' => [
                'lead-response',
                'custom_reminder_at',
                'isRequired',
                ['follow_up_reminder' => FollowUpReminderEnum::Custom],
                true,
            ],
            'edited response custom reminder' => [
                'edit-response',
                'custom_reminder_at',
                'isRequired',
                ['follow_up_reminder' => FollowUpReminderEnum::Custom],
                true,
            ],
            'renewal custom reminder' => [
                'renewal-response',
                'custom_reminder_at',
                'isRequired',
                ['follow_up_reminder' => FollowUpReminderEnum::Custom],
                true,
            ],
            'selected campaign audience' => ['campaign', 'selected_user_ids', 'isRequired', ['audience' => AudienceEnum::Selected], true],
            'custom campaign frequency' => ['campaign', 'custom_interval_minutes', 'isRequired', ['frequency' => FrequencyEnum::Custom], true],
            'event campaign events' => [
                'campaign',
                'events',
                'isRequired',
                ['workflow_type' => 'event', 'trigger_type' => TriggerTypeEnum::Event],
                true,
            ],
            'policy payment method' => [
                'policy-payment',
                'received_premium_payment_method_id',
                'isRequired',
                ['received_premium_payment_status' => TransactionStatusEnum::Completed],
                true,
            ],
            'pending policy payment method' => [
                'policy-payment',
                'received_premium_payment_method_id',
                'isRequired',
                ['received_premium_payment_status' => TransactionStatusEnum::Pending],
                false,
            ],
            'portal payment method' => [
                'portal-payment',
                'received_premium_payment_method_id',
                'isRequired',
                ['received_premium_payment_status' => TransactionStatusEnum::Completed],
                true,
            ],
            'transaction paid amount' => ['transaction', 'paid_amount', 'isRequired', ['status' => TransactionStatusEnum::Completed], true],
            'transaction credit label' => ['transaction', 'credit', 'label', ['transaction_type' => TransactionTypeEnum::Credit], 'Credit Amount'],
            'direct company payment needs no ledger' => ['payment-accounting', 'account_id', 'isRequired', ['kind' => PolicyPaymentKind::CompanyPayment], false],
            'premium receipt needs ledger' => ['payment-accounting', 'account_id', 'isRequired', ['kind' => PolicyPaymentKind::PremiumReceipt], true],
        ];
    }

    #[DataProvider('fieldCases')]
    public function test_real_field_callbacks_accept_enum_and_legacy_string_state(string $schema, string $field, string $property, array $states, mixed $expected): void
    {
        $settings = Mockery::mock(LeadSettingsService::class);
        $settings->shouldReceive('defaultFollowUpReminder')->andReturn(FollowUpReminderEnum::OneDayBefore);
        $this->app->instance(LeadSettingsService::class, $settings);
        $accounting = Mockery::mock(AccountingAvailability::class);
        $accounting->shouldReceive('enabled')->andReturnTrue();
        $this->app->instance(AccountingAvailability::class, $accounting);

        $components = match ($schema) {
            'lead' => LeadResource::form(Schema::make())->getComponents(withHidden: true),
            'campaign' => CampaignResource::form(Schema::make())->getComponents(withHidden: true),
            'hero' => [HeroSectionForm::make()],
            'sections' => [SectionBuilderForm::make()],
            'lead-response' => CreateLeadResponseAction::schema(),
            'edit-response' => (new ReflectionMethod(EditLeadResponseAction::class, 'schema'))->invoke(null),
            'renewal-response' => CreateRenewalResponseAction::schema(),
            'policy-payment' => (new ReflectionMethod(BuildsInsuranceForms::class, 'getPaymentFields'))->invoke(null, 'received', 'INR'),
            'portal-payment' => (new ReflectionMethod(BuildsPortalForms::class, 'getPaymentFields'))->invoke(null, 'received', 'INR'),
            'transaction' => TransactionResource::form(Schema::make())->getComponents(withHidden: true),
            'payment-accounting' => $this->paymentAccountingFields(),
        };
        $component = $this->findField($components, $field);
        self::assertNotNull($component, $schema . ':' . $field);
        $callback = (new ReflectionProperty($component, $property))->getValue($component);

        foreach ([
            $states,
            array_map(static fn (mixed $value): mixed => $value instanceof BackedEnum ? $value->value : $value, $states),
        ] as $values) {
            $get = Mockery::mock(Get::class);
            $get->shouldReceive('__invoke')->andReturnUsing(static fn (string $key): mixed => $values[$key] ?? null);
            self::assertSame($expected, $component->evaluate($callback, ['get' => $get, 'record' => null]));
        }
    }

    public function test_block_item_labels_handle_missing_or_invalid_repeater_identifiers(): void
    {
        $field = $this->findField([SectionBuilderForm::make()], 'blocks');
        self::assertNotNull($field);
        $callback = (new ReflectionProperty($field, 'itemLabel'))->getValue($field);
        foreach ([[], ['block_type_id' => ['unexpected' => 1]], ['block_type_id' => false]] as $state) {
            self::assertSame(__('cms::labels.website.block'), $field->evaluate($callback, ['state' => $state]));
        }
    }

    public function test_transaction_status_update_preserves_receivable_direction_with_enum_state(): void
    {
        $field = $this->findField(TransactionResource::form(Schema::make())->getComponents(withHidden: true), 'status');
        self::assertNotNull($field);
        $callbacks = (new ReflectionProperty($field, 'afterStateUpdated'))->getValue($field);
        self::assertNotEmpty($callbacks);

        foreach ([TransactionStatusEnum::Completed, TransactionStatusEnum::Completed->value] as $state) {
            $updates = [];
            $get = Mockery::mock(Get::class);
            $get->shouldReceive('__invoke')->andReturnUsing(static fn (string $key): mixed => $key === 'transaction_type' ? TransactionTypeEnum::Receivable : null);
            $set = Mockery::mock(Set::class);
            $set->shouldReceive('__invoke')->andReturnUsing(static function (string $key, mixed $value) use (&$updates): void {
                $updates[$key] = $value;
            });

            foreach ($callbacks as $callback) {
                $callback(
                    state: $state,
                    get: $get,
                    set: $set,
                );
            }

            self::assertSame(['transaction_type' => 'credit'], $updates);
        }
    }

    public function test_hrm_dashboard_heading_accepts_enum_and_scalar_status(): void
    {
        $service = Mockery::mock(HRMDashboardService::class);
        $service->shouldReceive('formattedRange')->andReturn('Test period');
        $this->app->instance(HRMDashboardService::class, $service);
        $page = new EnumCompatibilityHRMDashboard;
        $page->filters = ['employmentStatus' => EmploymentStatusEnum::Active];
        $heading = $page->getCustomSubheading();
        self::assertStringContainsString(EmploymentStatusEnum::Active->getLabel(), $heading);
        $page->filters = ['employmentStatus' => EmploymentStatusEnum::Active->value];
        self::assertSame($heading, $page->getCustomSubheading());
    }

    private function paymentAccountingFields(): array
    {
        $manager = new PolicyPaymentsRelationManager;
        $manager->ownerRecord = new MotorPolicy(['payment_scenario' => PolicyPaymentScenarioEnum::CustomerDirect]);

        return (new ReflectionMethod($manager, 'accountingFields'))->invoke($manager);
    }

    private function findField(array $components, string $name): ?Field
    {
        foreach ($components as $component) {
            if (! $component instanceof Component) {
                continue;
            }

            if ($component instanceof Field && $component->getName() === $name) {
                return $component;
            }

            foreach ((new ReflectionProperty($component, 'childComponents'))->getValue($component) as $children) {
                if (is_array($children) && ($found = $this->findField($children, $name))) {
                    return $found;
                }
            }
        }

        return null;
    }
}

class EnumCompatibilityHRMDashboard extends Dashboard
{
    use HRMDashboardFilters;
}
