<?php

declare(strict_types=1);

namespace Modules\Filament\Providers\Internal;

use BezhanSalleh\LanguageSwitch\LanguageSwitch;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\CreateAction;
use Filament\Actions\ExportAction;
use Filament\Actions\Exports\Downloaders\XlsxDownloader;
use Filament\Actions\Exports\Enums\ExportFormat;
use Filament\Actions\Exports\Jobs\ExportCsv;
use Filament\Actions\Exports\Models\Export;
use Filament\Actions\Imports\Jobs\ImportCsv;
use Filament\Actions\Imports\Models\Import;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\MorphToSelect;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\TimePicker;
use Filament\Navigation\NavigationGroup;
use Filament\Resources\Pages\CreateRecord;
use Filament\Resources\Pages\ListRecords;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema as FilamentSchema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\PaginationMode;
use Filament\Tables\Enums\RecordActionsPosition;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Guava\IconPicker\Forms\Components\IconPicker;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\HtmlString;
use Illuminate\Support\ServiceProvider;
use libphonenumber\PhoneNumberType;
use Malzariey\FilamentDaterangepickerFilter\Fields\DateRangePicker;
use Modules\Base\Contracts\TenantIdentifier;
use Modules\Base\Support\LocalizedDateTimeFormats;
use Modules\Filament\Actions\ActionModalPresentation;
use Modules\Filament\Forms\Components\RichContent\LegacyContentPlugin;
use Modules\Filament\Forms\HistoricalSelect;
use Modules\Filament\Forms\SelectPreloadPolicy;
use Modules\Filament\Forms\UploadHelp;
use Modules\Filament\Support\IndianFinancialYear;
use Modules\Filament\Support\MobileUi;
use Modules\Filament\Tables\HasScopedResizableColumns;
use Ysfkaya\FilamentPhoneInput\Forms\PhoneInput;
use Ysfkaya\FilamentPhoneInput\PhoneInputNumberType;

class FilamentDefaultsServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(Select::class, HistoricalSelect::class);
        $this->app->singleton(XlsxDownloader::class, \Modules\Filament\Actions\Exports\XlsxDownloader::class);
        $this->app->bind(ExportCsv::class, \Modules\Filament\Actions\Exports\Jobs\ExportCsv::class);
        $this->app->bind(ImportCsv::class, \Modules\Filament\Actions\Imports\Jobs\ImportCsv::class);
    }

    public function boot(): void
    {
        $this->configureMobileUi();
        $this->configureSchemaLayouts();
        $this->configureFormComponents();
        $this->configureCustomFormComponents();
        $this->configureMountableAction();
        $this->configureExportAction();
        $this->configureTable();
        $this->configureExportImportRelationships();
        $this->configureAction();
        $this->configureValidationAttributes();
        $this->configureNavigationGroup();
        $this->configureDateTimeDisplayFormats();
        $this->configureLanguageSwitch();
    }

    protected function configureMobileUi(): void
    {
        if (config('filament-infrastructure.mobile_ui.enabled') === false) {
            return;
        }

        if (config('filament-infrastructure.mobile_ui.disable_create_another', false)) {
            CreateAction::configureUsing(fn (CreateAction $action) => $action->createAnother(fn (): bool => ! MobileUi::deviceDefaultsEnabled()));
            if (config('filament-infrastructure.mobile_ui.enabled') === true) {
                CreateRecord::disableCreateAnother();
            }
        }
    }

    protected function configureSchemaLayouts(): void
    {
        Section::configureUsing(fn (Section $section): Section => $section->columnSpanFull());
        Grid::configureUsing(fn (Grid $grid): Grid => $grid->columnSpanFull());
        Fieldset::configureUsing(fn (Fieldset $fieldset): Fieldset => $fieldset->columnSpanFull());
    }

    protected function configureFormComponents(): void
    {
        RichEditor::configureUsing(static function (RichEditor $editor): void {
            $editor->plugins([LegacyContentPlugin::make()])
                ->toolbarButtons([
                    ['h1', 'h2', 'h3', 'h4', 'h5', 'h6'],
                    ['paragraph', 'bold', 'italic', 'strike', 'underline', 'superscript', 'subscript', 'lead', 'small'],
                    ['textColor', 'highlight', 'alignStart', 'alignCenter', 'alignEnd', 'alignJustify'],
                    ['link', 'bulletList', 'orderedList', 'checkedList', 'blockquote', 'horizontalRule'],
                    ['table', 'attachFiles', 'legacyGridBuilder', 'oembed', 'details'],
                    ['code', 'codeBlock', 'source', 'undo', 'redo'],
                ])
                ->minHeight('16rem')
                ->extraAttributes(['class' => 'max-w-full'], merge: true)
                ->fileAttachments(true)
                ->fileAttachmentsDisk('public')
                ->fileAttachmentsDirectory('images')
                ->fileAttachmentsVisibility('public')
                ->fileAttachmentsAcceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'image/svg+xml', 'application/pdf'])
                ->fileAttachmentsMaxSize(2042);
        });
        DateRangePicker::configureUsing(fn (DateRangePicker $component): DateRangePicker => $component
            ->timezone(fn (): string => config('app.timezone'))
            ->ranges(fn (): array => IndianFinancialYear::presets())
            ->extraInputAttributes(fn (DateRangePicker $picker): array => ['aria-label' => (string) ($picker->getPlaceholder() ?: $picker->getLabel())], merge: true)
            ->extraAttributes(fn (DateRangePicker $picker): array => in_array($picker->getRootContainer()->getStatePath(), ['tableFilters', 'tableDeferredFilters'], true)
                ? ['wire:ignore' => true]
                : [], merge: true));
        DatePicker::configureUsing(fn (DatePicker $component) => $component->native(false));
        DateTimePicker::configureUsing(fn (DateTimePicker $component) => $component->native(false));
        TimePicker::configureUsing(fn (TimePicker $component) => $component->native(false));
        Select::configureUsing(function (Select $component) {
            if ($component->getName() !== 'icon') {
                $component->native(false)
                    ->searchable()
                    ->preload(fn (Select $select): bool => SelectPreloadPolicy::shouldPreload($select))
                    ->optionsLimit(20);
            }
        });
        MorphToSelect::configureUsing(fn (MorphToSelect $component) => $component->native(false)
            ->searchable());
        SelectFilter::configureUsing(fn (SelectFilter $component) => $component->searchable());
        SpatieMediaLibraryFileUpload::configureUsing(fn (SpatieMediaLibraryFileUpload $component) => $component
            ->imagePreviewHeight('150')
            ->openable()
            ->downloadable()
            ->rules(['max:10240'])
            ->validationMessages([
                'max' => fn (SpatieMediaLibraryFileUpload $component): string => __('filament-infrastructure::messages.rules.media_upload.max_size_validation', ['size' => UploadHelp::maximumKiB($component) / 1024]),
            ])
            ->helperText(fn (SpatieMediaLibraryFileUpload $component): string => UploadHelp::for($component))
            ->hint(fn (SpatieMediaLibraryFileUpload $component): string => __('filament-infrastructure::messages.select_hint', ['size' => UploadHelp::maximumKiB($component) / 1024])));
        Repeater::configureUsing(fn (Repeater $component) => $component->compact()
            ->deleteAction(fn (Action $action) => $action->requiresConfirmation()));
    }

    protected function configureCustomFormComponents(): void
    {
        IconPicker::configureUsing(fn (IconPicker $component) => $component->columns([
            'default' => 1,
            'md' => 2,
            'xl' => 3,
            '2xl' => 5,
        ]));
        PhoneInput::configureUsing(fn (PhoneInput $component) => $component
            ->validateFor(type: PhoneNumberType::MOBILE)
            ->displayNumberFormat(PhoneInputNumberType::E164)
            ->focusNumberFormat(PhoneInputNumberType::E164)
            ->initialCountry('in')
            ->strictMode());
    }

    protected function configureMountableAction(): void
    {
        Action::configureUsing(ActionModalPresentation::configure(...), isImportant: true);
    }

    protected function configureExportAction(): void
    {
        ExportAction::configureUsing(fn (ExportAction $action) => $action->formats([ExportFormat::Xlsx]));
    }

    protected function configureTable(): void
    {
        TextColumn::configureUsing(fn (TextColumn $column): TextColumn => $column->placeholder(fn (TextColumn $column): HtmlString => new HtmlString('<span class="sr-only">' . e($column->getLabel()) . ': </span>—')));

        if (config('filament-infrastructure.mobile_ui.enabled') !== false && config('filament-infrastructure.mobile_ui.stacked_tables', true)) {
            Table::configureUsing(fn (Table $table) => $table->stackedOnMobile());
        }

        Table::configureUsing(function (Table $table) {
            $livewire = $table->getLivewire();
            $performance = $this->tablePerformanceOptions($table);

            if (in_array(HasScopedResizableColumns::class, class_uses_recursive($livewire), true)) {
                $table->dragReorderableColumns()
                    ->stickableColumns();
            }
            if ($performance === null) {
                $this->configureLegacyTableLoading($table);
            } elseif ($livewire instanceof ListRecords || ($livewire instanceof RelationManager && isset($livewire->ownerRecord))) {
                $table->defaultSort(fn (Builder $query): string => $this->tableSortColumn($query->getModel()), 'DESC');
            }

            $table->filtersTriggerAction(fn (Action $action) => $action->closeModalByClickingAway(true))
                ->extremePaginationLinks()
                ->recordActionsPosition(RecordActionsPosition::BeforeColumns)
                ->paginated([5, 10, 25])
                ->defaultPaginationPageOption(10)
                ->persistFiltersInSession()
                ->deferFilters();

            if ($performance !== null) {
                $table->enforcePaginationPageOptions(fn (Table $table): bool => $table->isPaginated());

                if (($performance['lazy_loaded'] ?? false) === true) {
                    $table->lazyLoaded();
                }

                if (($performance['simple_pagination'] ?? false) === true) {
                    $table->paginationMode(fn (Table $table): PaginationMode => $this->simplePaginationMode($table));
                }
            }
        });
        ActionGroup::configureUsing(fn (ActionGroup $actionGroup) => $actionGroup->dropdownPlacement('bottom'));
    }

    /**
     * @param class-string<Model> $modelClass
     */
    protected function tableMetadata(string $modelClass): array
    {
        $instance = new $modelClass;
        $tenantKey = hash('sha256', $instance->getConnection()->getDatabaseName());
        $connection = $instance->getConnectionName() ?? config('database.default');
        $cacheKey = implode(':', [
            'filament',
            'table_metadata',
            (string) $tenantKey,
            (string) $connection,
            $instance->getTable(),
        ]);

        return Cache::remember(
            $cacheKey,
            now()->addMinutes(5),
            function () use ($modelClass, $instance, $connection): array {
                $schema = Schema::connection((string) $connection);
                $defaultSort = $schema->hasColumn($instance->getTable(), 'created_at') ? 'created_at' : $instance->getKeyName();
                $shouldDefer = $modelClass::query()->select($instance->getQualifiedKeyName())->orderBy($instance->getQualifiedKeyName())->offset(10000)->limit(1)->exists();

                return [
                    'default_sort' => $defaultSort,
                    'should_defer' => $shouldDefer,
                ];
            }
        );
    }

    protected function configureExportImportRelationships(): void
    {
        Export::polymorphicUserRelationship();
        Import::polymorphicUserRelationship();
    }

    protected function configureAction(): void
    {
        // Filament Action covers page, table, form-component and bulk actions.
        Action::configureUsing(function (Action $action): void {
            // Strip the presentation suffix before selecting semantic defaults.
            // Per-action icon/color overrides still take priority.
            $presentation = match (ActionModalPresentation::baseName($action->getName())) {
                'view' => ['heroicon-o-eye', 'gray'],
                'edit' => ['heroicon-o-pencil-square', 'primary'],
                'create', 'createAnother' => ['heroicon-o-plus', 'primary'],
                'delete', 'deleteSelected', 'forceDelete', 'forceDeleteSelected', 'remove' => ['heroicon-o-trash', 'danger'],
                'restore', 'restoreSelected' => ['heroicon-o-arrow-uturn-left', 'success'],
                'replicate', 'clone' => ['heroicon-o-document-duplicate', 'primary'],
                'approve', 'confirm' => ['heroicon-o-check-circle', 'success'],
                'reject' => ['heroicon-o-x-circle', 'danger'],
                'cancel' => ['heroicon-o-x-mark', 'warning'],
                'review' => ['heroicon-o-eye', 'info'],
                'retry' => ['heroicon-o-arrow-path', 'info'],
                'send' => ['heroicon-o-paper-airplane', 'primary'],
                'refund' => ['heroicon-o-arrow-uturn-left', 'warning'],
                default => null,
            };

            if ($presentation !== null) {
                $action->icon($presentation[0])
                    ->color($presentation[1]);
            }
        }, isImportant: true);
    }

    protected function configureValidationAttributes(): void
    {
        Field::configureUsing(fn (Field $field) => $field->validationAttribute($field->getValidationAttribute()));
    }

    protected function configureNavigationGroup(): void
    {
        NavigationGroup::configureUsing(function (NavigationGroup $group): void {
            $label = $group->getLabel();

            if (is_string($label) && filled($label)) {
                $group->collapsed();
            }
        });
    }

    protected function configureDateTimeDisplayFormats(): void
    {
        Table::configureUsing(static function (Table $table): void {
            $table->defaultDateDisplayFormat(static fn (): string => LocalizedDateTimeFormats::date())
                ->defaultDateTimeDisplayFormat(static fn (): string => LocalizedDateTimeFormats::dateTime())
                ->defaultTimeDisplayFormat(static fn (): string => LocalizedDateTimeFormats::time());
        });

        FilamentSchema::configureUsing(static function (FilamentSchema $schema): void {
            $schema->defaultDateDisplayFormat(static fn (): string => LocalizedDateTimeFormats::date())
                ->defaultDateTimeDisplayFormat(static fn (): string => LocalizedDateTimeFormats::dateTime())
                ->defaultTimeDisplayFormat(static fn (): string => LocalizedDateTimeFormats::time());
        });

        DateTimePicker::configureUsing(static function (DateTimePicker $picker): void {
            $picker->defaultDateDisplayFormat(static fn (): string => LocalizedDateTimeFormats::date())
                ->defaultDateTimeDisplayFormat(static fn (): string => LocalizedDateTimeFormats::dateTime())
                ->defaultDateTimeWithSecondsDisplayFormat(static fn (): string => LocalizedDateTimeFormats::dateTime())
                ->defaultTimeDisplayFormat(static fn (): string => LocalizedDateTimeFormats::time())
                ->defaultTimeWithSecondsDisplayFormat(static fn (): string => LocalizedDateTimeFormats::time());
        });
    }

    protected function configureLanguageSwitch(): void
    {
        LanguageSwitch::configureUsing(function (LanguageSwitch $switch): void {
            $switch->visible(outsidePanels: false)
                ->locales(config('platform.localization.locales') ?? array_keys(config('laravellocalization.supportedLocales')))
                ->userPreferredLocale(config('app.locale'))
                ->nativeLabel(false);
        });
    }

    /** @return array{lazy_loaded?: bool, simple_pagination?: bool}|null */
    private function tablePerformanceOptions(Table $table): ?array
    {
        $settings = config('filament-infrastructure.table_performance', []);
        $panels = $settings['panels'] ?? [];

        if (! ($settings['enabled'] ?? false) || ($panels !== [] && ! in_array(Filament::getCurrentPanel()?->getId(), $panels, true))) {
            return null;
        }

        $options = $settings['tables'][$table->getLivewire()::class] ?? [];

        return is_array($options) ? $options : null;
    }

    private function simplePaginationMode(Table $table): PaginationMode
    {
        if (! $table->isPaginated() || ! $table->hasQuery() || $table->getContent() !== null
            || $table->getGroups() !== [] || $table->getBulkActions() !== [] || $table->isReorderable()
            || in_array('all', $table->getPaginationPageOptions(), true) || $table->hasSummary($table->getQuery(...))) {
            return PaginationMode::Default;
        }

        return PaginationMode::Simple;
    }

    private function tableSortColumn(Model $model): string
    {
        $connection = $model->getConnection();
        $identity = hash('sha256', implode('|', [$connection->getName(), $connection->getDatabaseName(), $model->getTable(), $model->getKeyName()]));
        $context = app(TenantIdentifier::class)->id() ?? 'central';
        $resolve = fn (): string => $connection->getSchemaBuilder()->hasColumn($model->getTable(), 'created_at') ? 'created_at' : $model->getKeyName();

        return rescue(fn (): string => Cache::memo()->remember("filament:table-sort:{$context}:{$identity}", now()->addMinutes(5), $resolve), $resolve);
    }

    private function configureLegacyTableLoading(Table $table): void
    {
        $livewire = $table->getLivewire();
        $modelClass = null;

        if ($livewire instanceof ListRecords) {
            $modelClass = $livewire->getModel();
        } elseif ($livewire instanceof RelationManager && isset($livewire->ownerRecord)) {
            $relationship = $livewire->getRelationshipName();
            $modelClass = $livewire->ownerRecord->{$relationship}()->getQuery()->getModel()::class;
        }

        if ($modelClass && is_subclass_of($modelClass, Model::class)) {
            $metadata = $this->tableMetadata($modelClass);
            $table->defaultSort(column: $metadata['default_sort'], direction: 'DESC');

            if ($metadata['should_defer']) {
                $table->lazyLoaded();
            }
        }
    }
}
