<?php

declare(strict_types=1);

namespace Modules\Developer\Tests\Feature;

use Filament\Actions\CreateAction;
use Filament\Forms\Components\Field;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Modules\Developer\Console\Commands\CheckAndManageLabels;
use Modules\Developer\Developer\ReviewedTranslations;
use Modules\Developer\Developer\TranslationSemanticAnalyzer;
use Modules\HRM\Filament\Resources\DepartmentResource\RelationManagers\MembershipsRelationManager;
use Modules\HRM\Models\Department;
use Modules\HRM\Models\Employee;
use ReflectionMethod;
use ReflectionProperty;
use Tests\TestCase;

class TranslationSemanticUsageTest extends TestCase
{
    private const MEMBERSHIPS = 'Modules/HRM/app/Filament/Resources/DepartmentResource/RelationManagers/MembershipsRelationManager.php';

    public function test_membership_action_and_attribute_regressions_are_detected_even_when_keys_exist(): void
    {
        $source = <<<'PHP_SOURCE'
<?php
use Filament\Actions\CreateAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\ToggleButtons;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\IconColumn;
return [
    CreateAction::make()->label(__('hrm::actions.left_at'))->schema([
        DatePicker::make('left_at')->label(__('hrm::actions.left_at')),
        ToggleButtons::make('is_active')->label(__('hrm::actions.is_active')),
    ]),
    TextColumn::make('left_at')->label(__('hrm::actions.left_at')),
    IconColumn::make('is_active')->label(__('hrm::actions.is_active')),
    TextColumn::make('reportsTo.user.name')->label(__('hrm::labels.user')),
];
PHP_SOURCE;
        $analyzer = $this->analyzer();
        $findings = $analyzer->analyze($source, self::MEMBERSHIPS);
        self::assertCount(6, $findings);
        self::assertSame('hrm::actions.assign_department_member', $findings[0]['suggested']);
        self::assertSame('hrm::labels.left_at', $findings[1]['suggested']);
        self::assertSame('hrm::labels.active', $findings[2]['suggested']);
        self::assertSame([], $analyzer->analyze($analyzer->repair($source, self::MEMBERSHIPS), self::MEMBERSHIPS));
    }

    public function test_shared_reviewed_caption_does_not_hide_a_wrong_create_operation(): void
    {
        $source = "<?php use Filament\\Actions\\CreateAction; return CreateAction::make()->label(__('hrm::labels.joined_at'));";
        self::assertArrayHasKey('hrm::labels.joined_at', ReviewedTranslations::sharedLabels());
        self::assertSame('hrm::actions.assign_department_member', $this->analyzer()->analyze($source, self::MEMBERSHIPS)[0]['suggested']);
        self::assertNotNull(ReviewedTranslations::usageCorrection(self::MEMBERSHIPS, CreateAction::class, null, 'label', 'hrm::actions.left_at'));
        self::assertNull(ReviewedTranslations::usageCorrection('Other.php', CreateAction::class, null, 'label', 'hrm::actions.left_at'));
    }

    public function test_ambiguous_valid_date_key_is_reported_without_automatic_replacement(): void
    {
        $source = "<?php use Filament\\Forms\\Components\\DatePicker; return DatePicker::make('left_at')->label(__('hrm::labels.joined_at'));";
        $findings = $this->analyzer()->analyze($source, self::MEMBERSHIPS);
        self::assertCount(1, $findings);
        self::assertFalse($findings[0]['automatic']);
        self::assertSame('hrm::labels.left_at', $findings[0]['suggested']);
        self::assertSame($source, $this->analyzer()->repair($source, self::MEMBERSHIPS));
    }

    public function test_repair_is_byte_safe_idempotent_and_does_not_change_identifiers_or_values(): void
    {
        $source = "<?php /* ₹ */ use Filament\\Forms\\Components\\TextInput; return TextInput::make('amount')->label(__('payment::actions.amount'));";
        $analyzer = $this->analyzer();
        $fixed = $analyzer->repair($source, 'Modules/Payment/Example.php');
        self::assertStringContainsString("TextInput::make('amount')", $fixed);
        self::assertStringContainsString("__('payment::labels.amount')", $fixed);
        self::assertStringContainsString('₹', $fixed);
        token_get_all($fixed, TOKEN_PARSE);
        self::assertSame($fixed, $analyzer->repair($fixed, 'Modules/Payment/Example.php'));
    }

    public function test_create_label_is_not_inferred_from_the_last_nested_form_field(): void
    {
        $source = "<?php use Filament\\Actions\\CreateAction; use Filament\\Forms\\Components\\DatePicker; return CreateAction::make()->label(__('hrm::actions.assign_department_member'))->schema([DatePicker::make('left_at')->label(__('hrm::labels.left_at'))]);";
        self::assertSame([], $this->analyzer()->analyze($source, self::MEMBERSHIPS));
    }

    public function test_management_command_detects_the_semantic_regression(): void
    {
        $source = "<?php use Filament\\Actions\\CreateAction; return CreateAction::make()->label(__('hrm::labels.joined_at'));";
        $command = app(CheckAndManageLabels::class);
        $findings = (new ReflectionMethod($command, 'referenceCategoryFindings'))->invoke($command, $source, self::MEMBERSHIPS);
        self::assertSame('hrm::actions.assign_department_member', $findings[0]['suggested']);
    }

    public function test_actual_membership_managers_display_operation_and_attribute_labels(): void
    {
        foreach ([
            MembershipsRelationManager::class => new Department,
            \Modules\HRM\Filament\Resources\EmployeeResource\RelationManagers\MembershipsRelationManager::class => new Employee,
        ] as $class => $owner) {
            $manager = app($class);
            $manager->ownerRecord = $owner;
            $table = $manager->table(new Table($manager));
            self::assertSame('Assign Department Member', $table->getHeaderActions()[0]->getLabel());
            $schema = $manager->form(Schema::make($manager));
            $fields = collect($schema->getFlatComponents())
                ->filter(fn ($component): bool => $component instanceof Field)
                ->keyBy(fn ($component): string => $component->getName());
            self::assertSame('Left At', $fields['left_at']->getLabel());
            self::assertSame('Active', $fields['is_active']->getLabel());
            self::assertSame('Active', $table->getColumns()['is_active']->getLabel());
            self::assertSame('Reports To', $table->getColumns()['reportsTo.user.name']->getLabel());
        }
    }

    public function test_field_keys_are_no_longer_migrated_globally_into_action_keys(): void
    {
        foreach (['hrm::labels.left_at', 'hrm::labels.is_active', 'incore::labels.to', 'incore::labels.third_party_claim'] as $key) {
            self::assertSame($key, ReviewedTranslations::canonicalKey($key));
        }
    }

    public function test_custom_operation_and_existing_but_wrong_values_require_semantic_review(): void
    {
        $source = "<?php use Filament\\Actions\\Action; return Action::make('approve_payment_modal')->label(__('payment::actions.approve'));";
        $analyzer = new TranslationSemanticAnalyzer(static fn (string $key): mixed => $key === 'payment::actions.approve' ? 'Left At' : null);
        $findings = $analyzer->analyze($source, 'Payment.php');
        self::assertCount(1, $findings);
        self::assertFalse($findings[0]['automatic']);
        self::assertSame($source, $analyzer->repair($source, 'Payment.php'));
    }

    public function test_conditional_labels_and_tab_constructors_are_checked_without_changing_parameters(): void
    {
        $source = "<?php use Filament\\Forms\\Components\\DatePicker; use Filament\\Schemas\\Components\\Tabs\\Tab; return [DatePicker::make('left_at')->label(fn () => __('hrm::actions.left_at')), Tab::make(__('iam::labels.tabs.resources'))];";
        $values = [
            'hrm::actions.left_at' => 'Left At',
            'hrm::labels.left_at' => 'Left At',
            'iam::labels.tabs.resources' => 'Resources',
            'iam::tabs.permissions.resources' => 'Resources',
        ];
        $analyzer = new TranslationSemanticAnalyzer(static fn (string $key): mixed => $values[$key] ?? null);
        $findings = $analyzer->analyze($source, self::MEMBERSHIPS);
        self::assertCount(2, $findings);
        self::assertSame('hrm::labels.left_at', $findings[0]['suggested']);
    }

    public function test_multiple_uses_of_the_same_key_on_one_line_keep_distinct_component_contexts(): void
    {
        $source = "<?php use Filament\\Actions\\CreateAction; use Filament\\Forms\\Components\\DatePicker; return [CreateAction::make()->label(__('hrm::actions.left_at')), DatePicker::make('left_at')->label(__('hrm::actions.left_at'))];";
        $command = app(CheckAndManageLabels::class);
        $findings = (new ReflectionMethod($command, 'referenceCategoryFindings'))->invoke($command, $source, self::MEMBERSHIPS);
        self::assertCount(2, $findings);
        self::assertSame('hrm::actions.assign_department_member', $findings[0]['suggested']);
        self::assertSame('hrm::labels.left_at', $findings[1]['suggested']);
    }

    public function test_literal_generation_uses_component_type_inside_action_classes(): void
    {
        $source = <<<'SOURCE'
<?php
namespace Modules\Filament\Components\Actions;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
class AdjustDateAction extends Action {
    protected function setUp(): void {
        $this->label('Adjust Date')->schema([DatePicker::make('left_at')->label('Left At')]);
    }
}
SOURCE;
        $command = app(CheckAndManageLabels::class);
        $calls = (new ReflectionMethod($command, 'runtimeLiteralCalls'))->invoke($command, $source);
        $byValue = array_column($calls, 'family', 'value');
        self::assertSame('actions', $byValue['Adjust Date']);
        self::assertSame('labels', $byValue['Left At']);
    }

    public function test_blade_buttons_are_checked_without_guessing_a_replacement(): void
    {
        $source = <<<'BLADE'
<button wire:click="approve"><span>{{ __('hrm::actions.left_at') }}</span></button>
BLADE;
        $findings = $this->analyzer()->analyze($source, 'Example.blade.php');
        self::assertCount(1, $findings);
        self::assertSame('approve', $findings[0]['identifier']);
        self::assertFalse($findings[0]['automatic']);
        self::assertSame($source, $this->analyzer()->repair($source, 'Example.blade.php'));
    }

    public function test_reviewed_context_exception_does_not_hide_a_changed_label_meaning(): void
    {
        $source = "<?php use Filament\\Forms\\Components\\TextInput; return TextInput::make('credit')->label(__('acct::labels.receivable_amount'));";
        $analyzer = new TranslationSemanticAnalyzer(static fn (string $key): mixed => ['acct::labels.receivable_amount' => 'Left At', 'acct::labels.credit' => 'Credit'][$key] ?? null);
        $findings = $analyzer->analyze($source, 'Modules/Acct/app/Filament/Resources/TransactionResource.php');
        self::assertCount(1, $findings);
        self::assertFalse($findings[0]['automatic']);
    }

    public function test_command_repairs_and_reports_scoped_changes_idempotently(): void
    {
        $source = "<?php use Filament\\Actions\\CreateAction; return CreateAction::make()->label(__('hrm::labels.joined_at'));";
        $command = app(CheckAndManageLabels::class);
        $repair = new ReflectionMethod($command, 'repairSemanticReferences');
        $fixed = $repair->invoke($command, $source, self::MEMBERSHIPS);
        self::assertStringContainsString('hrm::actions.assign_department_member', $fixed);
        self::assertSame($fixed, $repair->invoke($command, $fixed, self::MEMBERSHIPS));
        $changes = (new ReflectionProperty($command, 'semanticCorrections'))->getValue($command);
        self::assertCount(1, $changes);
        self::assertSame('hrm::labels.joined_at', $changes[0]['key']);
    }

    public function test_unresolved_dynamic_meaning_is_reported_but_matching_field_bindings_are_preserved(): void
    {
        $source = <<<'SOURCE'
<?php
use Filament\Forms\Components\TextInput;
return [
    TextInput::make('name')->label(__('cms::labels.website.' . $label)),
    TextInput::make($key)->label(__('cms::labels.website.' . $key)),
];
SOURCE;
        $findings = $this->analyzer()->analyze($source, 'Dynamic.php');
        self::assertCount(1, $findings);
        self::assertStringStartsWith('@dynamic:', $findings[0]['key']);
        self::assertFalse($findings[0]['automatic']);
        self::assertSame($source, $this->analyzer()->repair($source, 'Dynamic.php'));
    }

    private function analyzer(): TranslationSemanticAnalyzer
    {
        $values = [
            'hrm::actions.left_at' => 'Left At',
            'hrm::labels.left_at' => 'Left At',
            'hrm::labels.joined_at' => 'Joined At',
            'hrm::actions.is_active' => 'Active',
            'hrm::labels.active' => 'Active',
            'hrm::actions.assign_department_member' => 'Assign Department Member',
            'payment::actions.amount' => 'Amount',
            'payment::labels.amount' => 'Amount',
            'hrm::labels.user' => 'User',
            'hrm::labels.reports_to' => 'Reports To',
        ];

        return new TranslationSemanticAnalyzer(static fn (string $key): mixed => $values[$key] ?? null);
    }
}
