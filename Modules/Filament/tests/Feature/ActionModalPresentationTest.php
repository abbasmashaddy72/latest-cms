<?php

declare(strict_types=1);

namespace Modules\Filament\Tests\Feature;

use Dom\HTMLDocument;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Actions\ExportAction;
use Filament\Actions\ExportBulkAction;
use Filament\Actions\Exports\Exporter;
use Filament\Actions\Exports\Models\Export;
use Filament\Actions\ImportAction;
use Filament\Actions\Imports\Importer;
use Filament\Actions\Imports\Models\Import;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Illuminate\Support\Facades\Blade;
use Livewire\Component;
use Livewire\Livewire;
use Modules\Filament\Actions\ActionModalPresentation;
use Modules\IAM\Models\CentralUser;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use RuntimeException;
use Tests\TestCase;

class ActionModalPresentationTest extends TestCase
{
    public static function fieldCounts(): array
    {
        return [
            [0, Width::Large, false, 1],
            [2, Width::Large, false, 1],
            [5, Width::TwoExtraLarge, false, 2],
            [6, Width::FourExtraLarge, true, 2],
            [12, Width::FourExtraLarge, true, 2],
        ];
    }

    public function test_interactive_component_attributes_escape_javascript_values_without_leaking_blade_directives(): void
    {
        $value = "O'Reilly \"quoted\" </script><script>throw 'unsafe'</script> \u{2028} @unicode";
        $html = Blade::render(<<<'BLADE'
            <x-filament::button wire:click="selectTab({{ \Illuminate\Support\Js::from($value) }})">Inspect</x-filament::button>
            BLADE, ['value' => $value]);
        self::assertStringNotContainsString('@js(', $html);
        self::assertStringNotContainsString('<script>', $html);
        $document = HTMLDocument::createFromString('<!DOCTYPE html><html><head><title>Component</title></head><body>' . $html . '</body></html>', 0, 'UTF-8');
        $button = $document->getElementsByTagName('button')->item(0);
        self::assertNotNull($button);
        $expression = $button->getAttribute('wire:click');
        self::assertStringStartsWith('selectTab(', $expression);
        self::assertStringContainsString('O\\u0027Reilly', $expression);
        self::assertStringContainsString('\\u003C', $expression);
        self::assertStringContainsString('\\u2028', $expression);
    }

    #[DataProvider('fieldCounts')]
    public function test_mounted_nested_field_count_controls_presentation(int $count, Width $width, bool $drawer, int $columns): void
    {
        // Exercise adaptive presentation independently of the global slide-over policy.
        config()->set('filament-infrastructure.mobile_ui.slide_over_modals', false);

        $page = Livewire::test(ActionPresentationFixture::class, ['fieldCount' => $count])
            ->mountAction('settings_modal')
            ->assertActionMounted('settings_modal');
        $action = $page->instance()->getMountedAction();
        self::assertSame($width, $action->getModalWidth());
        self::assertSame($drawer, $action->isModalSlideOver());
        $schema = $page->instance()->getSchema('mountedActionSchema0');

        if ($schema !== null) {
            self::assertSame(1, $schema->getColumns('default'));
            self::assertSame($columns, $schema->getColumns('lg'));
        }
    }

    public function test_global_slide_over_flag_uses_action_modal_presentation(): void
    {
        $enabledKey = 'filament-infrastructure.mobile_ui.enabled';
        $slideOverKey = 'filament-infrastructure.mobile_ui.slide_over_modals';
        $previousEnabled = config($enabledKey);
        $previousSlideOver = config($slideOverKey);

        try {
            config()->set($enabledKey, true);
            config()->set($slideOverKey, false);

            // With the global option off, retain the existing smart defaults.
            self::assertFalse(Action::make('compact_modal')->isModalSlideOver());
            self::assertTrue(Action::make('longForm')->isModalSlideOver());

            config()->set($slideOverKey, true);

            // One policy owns global presentation; confirmation actions stay dialogs.
            self::assertTrue(Action::make('compact_modal')->isModalSlideOver());
            self::assertFalse(Action::make('longForm')->requiresConfirmation()->isModalSlideOver());
            self::assertFalse(Action::make('longForm')->slideOver(false)->isModalSlideOver());

            config()->set($enabledKey, false);
            self::assertFalse(Action::make('compact_modal')->isModalSlideOver());
        } finally {
            config()->set($enabledKey, $previousEnabled);
            config()->set($slideOverKey, $previousSlideOver);
        }
    }

    public function test_global_slide_over_keeps_mounted_confirmation_forms_as_dialogs(): void
    {
        config()->set('filament-infrastructure.mobile_ui.enabled', true);
        config()->set('filament-infrastructure.mobile_ui.slide_over_modals', true);

        $page = Livewire::test(ActionPresentationFixture::class, ['fieldCount' => 6])
            ->mountAction('settings_modal')
            ->assertActionMounted('settings_modal');
        $action = $page->instance()->getMountedAction();

        // Confirmations stay dialogs, while field-sensitive sizing and columns still work.
        self::assertFalse($action->isModalSlideOver());
        self::assertSame(Width::FourExtraLarge, $action->getModalWidth());
        self::assertSame(2, $page->instance()->getSchema('mountedActionSchema0')->getColumns('lg'));
    }

    public function test_native_import_export_presentation_is_preserved(): void
    {
        foreach ([ImportAction::class, ExportAction::class, ExportBulkAction::class] as $class) {
            $native = new $class('transfer');
            (new ReflectionMethod($class, 'setUp'))->invoke($native);
            $configured = $class::make('transfer');
            self::assertFalse($native->isModalSlideOver());
            self::assertSame($native->isModalSlideOver(), $configured->isModalSlideOver(), $class);
            self::assertSame($native->getModalWidth(), $configured->getModalWidth(), $class);
        }
    }

    public function test_dynamic_schema_reclassifies_after_livewire_updates(): void
    {
        // Exercise adaptive presentation independently of the global slide-over policy.
        config()->set('filament-infrastructure.mobile_ui.slide_over_modals', false);

        $page = Livewire::test(ActionPresentationFixture::class, ['fieldCount' => 6])->mountAction('settings_modal');
        self::assertTrue($page->instance()->getMountedAction()->isModalSlideOver());
        $page->setActionData(['show_more' => false]);
        self::assertFalse($page->instance()->getMountedAction()->isModalSlideOver());
        self::assertSame(Width::Large, $page->instance()->getMountedAction()->getModalWidth());
        self::assertSame(1, $page->instance()->getSchema('mountedActionSchema0')->getColumns('lg'));
    }

    public function test_empty_repeaters_count_nested_inputs_once_and_ignore_noninteractive_fields(): void
    {
        // Exercise adaptive presentation independently of the global slide-over policy.
        config()->set('filament-infrastructure.mobile_ui.slide_over_modals', false);

        $page = Livewire::test(ActionPresentationFixture::class, ['fieldCount' => 2, 'useRepeater' => true])->mountAction('settings_modal');
        self::assertSame(6, ActionModalPresentation::mountedFieldCount($page->instance()->getMountedAction()));
        self::assertTrue($page->instance()->getMountedAction()->isModalSlideOver());
    }

    public function test_explicit_schema_columns_are_preserved(): void
    {
        // Exercise adaptive presentation independently of the global slide-over policy.
        config()->set('filament-infrastructure.mobile_ui.slide_over_modals', false);

        $page = Livewire::test(ActionPresentationFixture::class, ['fieldCount' => 6, 'singleColumn' => true])->mountAction('settings_modal');
        self::assertTrue($page->instance()->getMountedAction()->isModalSlideOver());
        self::assertSame(1, $page->instance()->getSchema('mountedActionSchema0')->getColumns('lg'));
    }

    public function test_transfer_forms_keep_native_single_column_layout_and_export_width_options(): void
    {
        $livewire = new ActionPresentationFixture;
        $import = ImportAction::make()
            ->importer(PresentationImporter::class)
            ->livewire($livewire);
        $export = ExportAction::make()
            ->exporter(PresentationExporter::class)
            ->livewire($livewire);

        foreach ([$import, $export] as $action) {
            $schema = $action->getSchema(Schema::make($livewire));
            self::assertSame(1, $schema->getColumns('default'));
            self::assertNull($schema->getColumns('lg'));
            $fieldset = collect($schema->getComponents(withHidden: true))->first(fn ($component): bool => $component instanceof Fieldset);
            self::assertNotNull($fieldset);
            self::assertSame(1, $fieldset->getColumns('lg'));
        }
        $export->columnMappingColumns(2);
        self::assertSame(Width::ThreeExtraLarge, $export->getModalWidth());
    }

    public function test_registered_action_preserves_authorization_validation_and_execution(): void
    {
        $page = Livewire::test(ActionPresentationFixture::class, ['fieldCount' => 2]);
        $page->mountAction('settings_modal')->callMountedAction()->assertHasActionErrors(['field_0' => 'required']);
        $page->setActionData(['field_0' => 'First', 'field_1' => 'Second'])->callMountedAction()
            ->assertSet('executed', ['field_0' => 'First', 'field_1' => 'Second']);
        Livewire::test(ActionPresentationFixture::class, ['fieldCount' => 2])->set('allowed', false)
            ->mountAction('settings_modal')->assertActionNotMounted('settings_modal')->assertSet('executed', []);
    }

    public function test_compact_names_work_across_all_mountable_action_surfaces(): void
    {
        // Exercise adaptive presentation independently of the global slide-over policy.
        config()->set('filament-infrastructure.mobile_ui.slide_over_modals', false);

        foreach ([
            Action::make('reviewDeliveryModal'),
            Action::make('reviewDeliveryModal'),
            Action::make('test_email_modal'),
            BulkAction::make('markReviewedDialog'),
            Action::make('approveDialog'),
        ] as $action) {
            self::assertFalse($action->isModalSlideOver());
            self::assertSame(Width::Large, $action->getModalWidth());
        }
    }

    public function test_large_forms_and_wizards_remain_slide_overs_without_a_compact_name(): void
    {
        // This callback is deliberately unsafe before mounting: global defaults
        // must not evaluate form data or callbacks just to decide modal layout.
        $action = Action::make('bulkUpdateTransaction')->schema(fn (): array => throw new RuntimeException('Form evaluated too early'));

        self::assertTrue($action->isModalSlideOver());
        self::assertSame(Width::FourExtraLarge, $action->getModalWidth());

        self::assertFalse(ActionModalPresentation::isCompact('bulkUpdateTransaction'));
        self::assertTrue(ActionModalPresentation::isCompact('remove_dialog'));
        self::assertTrue(ActionModalPresentation::isCompact('delete'));
    }

    public function test_semantic_defaults_use_original_action_name_and_keep_overrides(): void
    {
        $action = Action::make('approveModal');

        self::assertSame('heroicon-o-check-circle', $action->getIcon());
        self::assertSame('success', $action->getColor());
        self::assertSame('approve', ActionModalPresentation::baseName('approveModal'));

        $overridden = Action::make('rejectModal')
            ->icon('heroicon-o-exclamation-triangle')
            ->color('warning')
            ->slideOver(true)
            ->modalWidth(Width::SixExtraLarge);

        self::assertSame('heroicon-o-exclamation-triangle', $overridden->getIcon());
        self::assertSame('warning', $overridden->getColor());
        self::assertTrue($overridden->isModalSlideOver());
        self::assertSame(Width::SixExtraLarge, $overridden->getModalWidth());
    }

    public function test_external_action_identifiers_can_still_override_modal_layout(): void
    {
        $action = Action::make('editAttendance')->slideOver(false);

        self::assertSame('editAttendance', $action->getName());
        self::assertFalse($action->isModalSlideOver());
    }
}

class ActionPresentationFixture extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    public int $fieldCount = 0;

    public bool $allowed = true;

    public array $executed = [];

    public bool $useRepeater = false;

    public bool $singleColumn = false;

    public function settings_modal(): Action
    {
        return Action::make('settings_modal')
            ->requiresConfirmation()
            ->authorize(fn (): bool => $this->allowed)
            ->schema(function (Schema $schema): array|Schema {
                $fields = [];

                for ($i = 0; $i < $this->fieldCount; $i++) {
                    $index = $i;
                    $fields[] = TextInput::make('field_' . $i)
                        ->required()
                        ->visible(fn (Get $get): bool => $index < 2 || $get('show_more') !== false);
                }

                if ($this->useRepeater) {
                    $fields[] = Repeater::make('entries')
                        ->defaultItems(0)
                        ->schema([
                            TextInput::make('a'),
                            TextInput::make('b'),
                            TextInput::make('c'),
                            TextInput::make('d'),
                        ]);
                }
                $components = [
                    Section::make('Settings')
                        ->schema([
                            TextInput::make('disabled')->disabled(),
                            TextInput::make('readonly')->readOnly(),
                            Hidden::make('internal'),
                            Hidden::make('show_more')->default(true),
                            TextEntry::make('summary')->state('Read-only summary'),
                            Group::make()->schema($fields),
                        ]),
                ];

                return $this->singleColumn ? $schema->components($components)
                    ->columns(['default' => 1, 'lg' => 1]) : $components;
            })
            ->action(function (array $data): void {
                unset($data['internal'], $data['readonly'], $data['show_more']);
                $this->executed = $data;
            });
    }

    public function render(): string
    {
        return '<div><x-filament-actions::modals /></div>';
    }
}

class PresentationImporter extends Importer
{
    protected static ?string $model = CentralUser::class;

    public static function getColumns(): array
    {
        return [];
    }

    public static function getCompletedNotificationBody(Import $import): string
    {
        return '';
    }
}

class PresentationExporter extends Exporter
{
    protected static ?string $model = CentralUser::class;

    public static function getColumns(): array
    {
        return [];
    }

    public static function getCompletedNotificationBody(Export $export): string
    {
        return '';
    }
}
