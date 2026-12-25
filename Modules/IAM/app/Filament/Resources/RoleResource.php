<?php

declare(strict_types=1);

namespace Modules\IAM\Filament\Resources;

use BezhanSalleh\FilamentShield\Facades\FilamentShield;
use BezhanSalleh\FilamentShield\FilamentShieldPlugin;
use BezhanSalleh\FilamentShield\Support\Utils;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\WidgetConfiguration;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Unique;
use Illuminate\Validation\ValidationException;
use LogicException;
use Modules\Base\Modules\ModuleRegistry;
use Modules\IAM\Authorization\GrantManager;
use Modules\IAM\Authorization\PermissionIdentifier;
use Modules\IAM\Authorization\ShieldPermissionCatalogue;
use Modules\IAM\Filament\Resources\RoleResource\Pages\CreateRole;
use Modules\IAM\Filament\Resources\RoleResource\Pages\EditRole;
use Modules\IAM\Filament\Resources\RoleResource\Pages\ListRoles;
use Modules\IAM\Filament\Resources\RoleResource\Pages\ViewRole;
use Modules\IAM\Support\UserContext;
use Modules\Tenant\Filament\Resources\EntitledResource;
use Modules\Tenant\Permissions\PermissionRegistry;
use Spatie\Permission\Models\Role;
use UnitEnum;

class RoleResource extends EntitledResource
{
    protected static string $requiredModule = 'iam';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Grid::make()
                ->schema([
                    Section::make(__('iam::labels.section.role_details'))
                        ->description(__('iam::labels.section.role_details_description'))
                        ->icon('tabler-shield-lock')
                        ->schema([
                            TextInput::make('name')
                                ->label(__('iam::labels.name'))
                                ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule): Unique => $rule->where('guard_name', UserContext::guard()))
                                // Permission edits are allowed, but the canonical
                                // Super Admin role identity must not be renamed.
                                ->readOnly(fn (?Role $record): bool => $record?->name === Utils::getSuperAdminName())
                                ->required(),
                            TextInput::make('guard_name')
                                ->label(__('iam::labels.guard_name'))
                                ->default(fn (): string => UserContext::guard())
                                ->nullable()
                                ->readOnly(),
                            Toggle::make('select_all')
                                ->onIcon('heroicon-s-shield-check')
                                ->offIcon('heroicon-s-shield-exclamation')
                                ->label(__('iam::labels.select_all'))
                                ->helperText(__('iam::messages.select_all_permissions_helper'))
                                ->live()
                                ->afterStateUpdated(static function (Set $set, ?bool $state): void {
                                    foreach (static::selectAllPermissionStates($state === true) as $field => $permissions) {
                                        $set($field, $permissions);
                                    }
                                })
                                ->dehydrated(false)
                                ->hiddenOn('view'),
                        ])
                        ->columns([
                            'default' => 1,
                            'md' => 2,
                            'xl' => 3,
                        ]),
                ]),
            Tabs::make('permissions')
                ->label(__('iam::labels.tabs.permissions'))
                ->contained()
                ->tabs([
                    static::getTabFormComponentForResources(),
                    static::getTabFormComponentForPage(),
                    static::getTabFormComponentForWidget(),
                    static::getTabFormComponentForCustomPermissions(),
                ])
                ->columnSpan('full'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')
                ->badge()
                ->label(__('iam::labels.name'))
                ->formatStateUsing(fn ($state): string => Str::headline($state))
                ->colors(['primary'])
                ->searchable(),
            TextColumn::make('guard_name')
                ->badge()
                ->label(__('iam::labels.guard_name')),
            TextColumn::make('permissions_count')
                ->badge()
                ->label(__('iam::labels.permissions'))
                ->counts('permissions')
                ->colors(['success']),
            TextColumn::make('updated_at')
                ->label(__('iam::labels.updated_at'))
                ->dateTime(),
        ])
            ->defaultSort('name')
            ->recordActions([
                ActionGroup::make([
                    ViewAction::make(),
                    EditAction::make(),
                    DeleteAction::make(),
                ]),
            ])
            ->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()->authorizeIndividualRecords('delete')])]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRoles::route('/'),
            'create' => CreateRole::route('/create'),
            'view' => ViewRole::route('/{record}'),
            'edit' => EditRole::route('/{record}/edit'),
        ];
    }

    public static function getCluster(): ?string
    {
        return Utils::getResourceCluster() ?? static::$cluster;
    }

    public static function getModel(): string
    {
        return Utils::getRoleModel();
    }

    public static function getModelLabel(): string
    {
        return __('iam::navigations.role');
    }

    public static function getPluralModelLabel(): string
    {
        return __('iam::navigations.roles');
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::shield()->shouldRegisterNavigation();
    }

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return static::shield()->getNavigationGroup();
    }

    public static function getNavigationLabel(): string
    {
        return __('iam::navigations.roles');
    }

    public static function getNavigationIcon(): string
    {
        return __('filament-shield::filament-shield.nav.role.icon');
    }

    public static function getNavigationSort(): ?int
    {
        return static::shield()->getNavigationSort();
    }

    public static function getSlug(?Panel $panel = null): string
    {
        return Utils::getResourceSlug();
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('guard_name', UserContext::guard());
    }

    public static function getNavigationBadge(): ?string
    {
        return static::shield()->getNavigationBadge();
    }

    public static function isScopedToTenant(): bool
    {
        return static::shield()->isScopedToTenant();
    }

    public static function canGloballySearch(): bool
    {
        return static::shield()->isGloballySearchable() && count(static::getGloballySearchableAttributes()) && static::canViewAny();
    }

    public static function getResourceEntitiesSchema(): ?array
    {
        return collect(static::panelResourceEntities())
            ->sortKeys()
            ->map(function ($entity) {
                $sectionLabel = strval(static::shield()
                    ->hasLocalizedPermissionLabels() ? FilamentShield::getLocalizedResourceLabel($entity['fqcn']) : Str::headline(str_replace('::', ' ', $entity['fqcn']::getModelLabel())));

                return Section::make($sectionLabel)
                    ->description(fn (): ?string => Utils::showModelPath($entity['fqcn']) ?: null)
                    ->compact()
                    ->schema([static::getCheckBoxListComponentForResource($entity)])
                    ->columnSpan(static::shield()->getSectionColumnSpan())
                    ->collapsible();
            })->toArray();
    }

    public static function getResourceTabBadgeCount(): ?int
    {
        return collect(static::panelResourceEntities())
            ->map(fn ($resource) => count(static::getResourcePermissionOptions($resource)))
            ->sum();
    }

    public static function getResourcePermissionOptions(array $entity): array
    {
        $catalogue = app(ShieldPermissionCatalogue::class);
        $declared = $catalogue->resourceDefinition($entity['fqcn']);
        $runtimePrefixes = $catalogue->runtimeResourcePrefixes($entity['fqcn']);
        $prefixes = $declared !== null
            ? $catalogue->resourcePrefixes($entity['fqcn'], $declared)
            : ($runtimePrefixes ?: (array) config('insure360-shield.resource_defaults', []));

        if ($declared !== null && $runtimePrefixes !== []) {
            $prefixes = array_values(array_intersect($prefixes, $runtimePrefixes));
        }

        return collect($prefixes)
            ->mapWithKeys(function (string $prefix) use ($entity, $declared): array {
                $identifier = $declared['identifier'] ?? $entity['resource'];

                if (in_array($prefix, $declared['underscored'] ?? [], true)) {
                    $identifier = str_replace('::', '_', $identifier);
                }
                $name = $prefix . '_' . $identifier;
                $label = static::shield()->hasLocalizedPermissionLabels()
                    ? FilamentShield::getAffixLabel($prefix)
                    : Str::headline($prefix);

                if (static::shield()->hasSimpleResourcePermissionView()) {
                    $label .= ' ' . Str::headline(str_replace('::', ' ', $entity['fqcn']::getModelLabel()));
                }

                return [$name => $label];
            })->all();
    }

    /**
     * @param Role|null $record
     */
    public static function hydrateRecordPermissionState(Component $component, string $operation, array $permissions, ?Model $record): void
    {
        if (! in_array($operation, [
            'edit',
            'view',
        ]) || blank($record)) {
            return;
        }
        // checkPermissionTo() throws if a registered permission has not yet
        // been generated; loading the role's existing grants is both safe and
        // dramatically cheaper than one permission lookup per checkbox.
        $record->loadMissing('permissions');
        $granted = array_fill_keys($record->permissions->pluck('name')->all(), true);
        $selected = array_keys(array_intersect_key($permissions, $granted));
        $component->state($selected);
    }

    public static function getPageOptions(): array
    {
        return collect(static::panelPageEntities())
            ->flatMap(fn ($page) => [
                $page['permission'] => static::shield()
                    ->hasLocalizedPermissionLabels() ? FilamentShield::getLocalizedPageLabel($page['class']) : Str::headline(Str::after($page['permission'], 'page_')),
            ])->toArray();
    }

    public static function getWidgetOptions(): array
    {
        $labels = [];

        foreach (app(ModuleRegistry::class)->all() as $module) {
            foreach ($module->widgets as $widget) {
                $labels[$widget->capability] = $widget->getLabel();
            }
        }

        return collect(static::panelWidgetEntities())
            ->mapWithKeys(static function (array $widget) use ($labels): array {
                $label = match (true) {
                    isset($labels[$widget['class']]) => implode(' / ', array_unique(array_map(static fn (string $class): string => $labels[$class] ?? Str::headline(class_basename($class)), $widget['classes']))),
                    count($widget['classes']) > 1 => Str::headline(Str::after($widget['permission'], 'widget_')),
                    static::shield()->hasLocalizedPermissionLabels() => FilamentShield::getLocalizedWidgetLabel($widget['class']),
                    default => Str::headline(Str::after($widget['permission'], 'widget_')),
                };

                return [$widget['permission'] => $label];
            })->toArray();
    }

    /** @return array<string, string> */
    public static function getCustomPermissionOptions(): array
    {
        $panel = Filament::getCurrentOrDefaultPanel();

        if ($panel === null || ! Utils::isCustomPermissionTabEnabled()
            || $panel->getAuthGuard() !== UserContext::guard()) {
            return [];
        }

        $options = app(ShieldPermissionCatalogue::class)->customForPanel($panel->getId());

        if (tenancy()->initialized) {
            $options = array_intersect_key(
                $options,
                array_flip(app(PermissionRegistry::class)->validFor(tenant())),
            );
        }

        return $options;
    }

    /**
     * Present the *same* panel-filtered custom permissions in module and topic
     * groups. Only labels and grouping change; database keys are unchanged.
     *
     * @return array<string, array<string, array<string, string>>>
     */
    public static function getCustomPermissionGroups(): array
    {
        $panel = Filament::getCurrentOrDefaultPanel();
        $available = static::getCustomPermissionOptions();

        if ($panel === null || $available === []) {
            return [];
        }

        $groups = [];
        $definitions = app(ShieldPermissionCatalogue::class)->customDefinitionsForPanel($panel->getId());

        foreach ($definitions as $name => $entry) {
            if (! array_key_exists($name, $available)) {
                continue;
            }

            $module = $entry['module'];
            $topic = $entry['group'] ?: __('iam::labels.custom_permission_other_actions');
            $groups[$module][$topic][$name] = $entry['label'] ?: Str::headline(str_replace('::', '_', $name));
        }

        ksort($groups);

        foreach ($groups as &$topics) {
            ksort($topics);

            foreach ($topics as &$options) {
                uksort($options, static fn (string $left, string $right): int => strnatcasecmp($options[$left], $options[$right]));
            }
            unset($options);
        }
        unset($topics);

        return $groups;
    }

    /** @return list<Component> */
    public static function getCustomPermissionSections(): array
    {
        $sections = [];

        foreach (static::getCustomPermissionGroups() as $module => $topics) {
            $fields = [];
            $count = 0;

            foreach ($topics as $topic => $options) {
                $count += count($options);
                $fields[] = static::getCheckboxListFormComponent(
                    'custom_' . $module . '_' . Str::slug($topic, '_'),
                    $options,
                    false,
                    $topic,
                    2,
                );
            }

            $sections[] = Section::make(static::customModuleLabel($module))
                ->description(__('iam::labels.custom_permission_count', ['count' => $count]))
                ->schema($fields)
                ->compact()
                ->collapsible()
                ->columnSpan(1);
        }

        return $sections;
    }

    /**
     * Permission keys currently manageable in this Filament panel ONLY.
     * Used both to validate submitted checkbox values and to preserve grants
     * belonging to other panels during an edit.
     *
     * @return list<string>
     */
    public static function panelPermissionNames(): array
    {
        $options = [];

        foreach (static::panelResourceEntities() as $resource) {
            $options += static::getResourcePermissionOptions($resource);
        }
        $options += static::getPageOptions();
        $options += static::getWidgetOptions();
        $options += static::getCustomPermissionOptions();

        if (tenancy()->initialized) {
            // Diagnostic discovery can show extra keys, but never delegate them.
            $options = array_intersect_key(
                $options,
                array_flip(app(PermissionRegistry::class)->validFor(tenant())),
            );
        }

        return array_keys($options);
    }

    /**
     * Validate against actual Filament panel registrations, never the entire
     * guard catalogue. A crafted Livewire request must not grant permissions
     * hidden from the current form.
     *
     * @return list<string>
     */
    public static function selectedPermissionNames(array $data): array
    {
        $selected = collect($data)
            ->except(['name', 'guard_name', 'select_all'])
            ->flatten()
            ->filter(static fn (mixed $value): bool => is_string($value) && $value !== '')
            ->unique()
            ->values()
            ->all();

        $available = array_fill_keys(static::panelPermissionNames(), true);

        foreach ($selected as $name) {
            if (! isset($available[$name])) {
                throw ValidationException::withMessages(['permissions' => 'A permission does not belong to the current Filament panel or is unavailable.']);
            }
        }

        return $selected;
    }

    public static function getTabFormComponentForResources(): Tab
    {
        return static::shield()
            ->hasSimpleResourcePermissionView() ? static::getTabFormComponentForSimpleResourcePermissionsView() : Tab::make('resources')
            ->label(__('iam::tabs.permissions.resources'))
            ->visible(fn (): bool => (bool) Utils::isResourceTabEnabled())
            ->badge(static::getResourceTabBadgeCount())
            ->schema([
                Grid::make()
                    ->schema(static::getResourceEntitiesSchema())
                    ->columns(static::shield()->getGridColumns()),
            ]);
    }

    public static function getCheckBoxListComponentForResource(array $entity): Component
    {
        $permissionsArray = static::getResourcePermissionOptions($entity);

        return static::getCheckboxListFormComponent($entity['resource'], $permissionsArray, false);
    }

    public static function getTabFormComponentForPage(): Tab
    {
        $options = static::getPageOptions();
        $count = count($options);

        return Tab::make('pages')
            ->label(__('iam::tabs.permissions.pages'))
            ->visible(fn (): bool => (bool) Utils::isPageTabEnabled() && $count > 0)
            ->badge($count)
            ->schema([
                Grid::make()
                    ->schema(static::getGroupedCheckboxSections('pages_tab', $options))
                    ->columns(static::shield()->getGridColumns()),
            ]);
    }

    public static function getTabFormComponentForWidget(): Tab
    {
        $options = static::getWidgetOptions();
        $count = count($options);

        return Tab::make('widgets')
            ->label(__('iam::tabs.permissions.widgets'))
            ->visible(fn (): bool => (bool) Utils::isWidgetTabEnabled() && $count > 0)
            ->badge($count)
            ->schema([
                Grid::make()
                    ->schema(static::getGroupedCheckboxSections('widgets_tab', $options))
                    ->columns(static::shield()->getGridColumns()),
            ]);
    }

    public static function getTabFormComponentForCustomPermissions(): Tab
    {
        $options = static::getCustomPermissionOptions();
        $count = count($options);

        return Tab::make('custom')
            ->label(__('iam::tabs.permissions.custom_permissions'))
            ->visible(fn (): bool => (bool) Utils::isCustomPermissionTabEnabled() && $count > 0)
            ->badge($count)
            ->schema([
                Grid::make()
                    ->schema(static::getCustomPermissionSections())
                    ->columns([
                        'default' => 1,
                        'xl' => 2,
                    ]),
            ]);
    }

    public static function getTabFormComponentForSimpleResourcePermissionsView(): Tab
    {
        $options = collect(static::panelResourceEntities())
            ->flatMap(static fn (array $entity): array => static::getResourcePermissionOptions($entity))
            ->all();
        $count = count($options);

        return Tab::make('resources')
            ->label(__('iam::tabs.permissions.resources'))
            ->visible(fn (): bool => (bool) Utils::isResourceTabEnabled() && $count > 0)
            ->badge($count)
            ->schema([static::getCheckboxListFormComponent('resources_tab', $options)]);
    }

    public static function getCheckboxListFormComponent(
        string $name,
        array $options,
        bool $searchable = false,
        string $label = '',
        ?int $columns = null,
    ): Component {
        return CheckboxList::make($name)
            ->label($label)
            ->hiddenLabel($label === '')
            ->options(fn (): array => tenancy()->initialized && ! config('tenant.permission_discovery_include_unentitled', false)
                ? array_intersect_key($options, array_flip(app(PermissionRegistry::class)->validFor(tenant())))
                : $options)
            // Keep diagnostic-only and out-of-scope grants visible but not editable.
            // The same allowlist is used by Select All and the server-side save.
            ->disableOptionWhen(static fn (string $value): bool => ! isset(static::delegablePermissionSet()[$value]))
            ->helperText(fn (): ?string => tenancy()->initialized && config('tenant.permission_discovery_include_unentitled', false)
                ? __('iam::messages.role_but_help') : null)
            ->searchable($searchable)
            ->afterStateHydrated(fn (Component $component, string $operation, ?Role $record) => static::hydrateRecordPermissionState(
                component: $component,
                operation: $operation,
                permissions: $operation === 'view' ? $options : array_intersect_key($options, static::delegablePermissionSet()),
                record: $record
            ))
            // Empty checkbox arrays must be saved to allow revocation.
            ->dehydrated(true)
            ->gridDirection('row')
            ->columns($columns ?? static::shield()->getCheckboxListColumns())
            ->columnSpan(static::shield()->getCheckboxListColumnSpan());
    }

    /**
     * The exact CheckboxList field names rendered by the RoleResource form.
     * Keep this mapping consistent with the grouped/custom list UI so that
     * Select All also covers off-screen, collapsed, and unsearched fields.
     *
     * @return array<string, array<string, string>>
     */
    public static function permissionCheckboxGroups(): array
    {
        $groups = [];

        if (Utils::isResourceTabEnabled()) {
            $resources = static::panelResourceEntities();

            if (static::shield()->hasSimpleResourcePermissionView()) {
                $options = [];

                foreach ($resources as $entity) {
                    $options += static::getResourcePermissionOptions($entity);
                }
                $groups['resources_tab'] = $options;
            } else {
                foreach ($resources as $entity) {
                    $groups[$entity['resource']] = static::getResourcePermissionOptions($entity);
                }
            }
        }

        if (Utils::isPageTabEnabled()) {
            $groups += static::groupedCheckboxOptions('pages_tab', static::getPageOptions());
        }

        if (Utils::isWidgetTabEnabled()) {
            $groups += static::groupedCheckboxOptions('widgets_tab', static::getWidgetOptions());
        }

        if (Utils::isCustomPermissionTabEnabled()) {
            foreach (static::getCustomPermissionGroups() as $module => $topics) {
                foreach ($topics as $topic => $options) {
                    $groups['custom_' . $module . '_' . Str::slug($topic, '_')] = $options;
                }
            }
        }

        $delegable = static::delegablePermissionSet();

        foreach ($groups as $field => $options) {
            $groups[$field] = array_intersect_key($options, $delegable);
        }

        return $groups;
    }

    /**
     * Select only currently available, persisted, actor-delegable grants.
     * This is UI convenience, not an authorization bypass: GrantManager
     * rechecks every submitted name before writing any role permissions.
     *
     * @return array<string, list<string>>
     */
    public static function selectAllPermissionStates(bool $select): array
    {
        $groups = static::permissionCheckboxGroups();

        if (! $select) {
            return array_map(static fn (): array => [], $groups);
        }

        return array_map(static fn (array $options): array => array_keys($options), $groups);
    }

    /**
     * The form's actual editable permissions. Do not include another panel's
     * permissions or grants which the acting administrator cannot delegate.
     * EditRole uses this list to preserve non-delegable existing role grants.
     *
     * @return list<string>
     */
    public static function delegablePanelPermissionNames(): array
    {
        return array_keys(static::delegablePermissionSet());
    }

    public static function getGroupedCheckboxSections(string $name, array $options): array
    {
        $groups = static::groupedCheckboxOptions($name, $options);

        if (isset($groups[$name])) {
            return [static::getCheckboxListFormComponent($name, $options)];
        }

        $sections = [];

        foreach ($groups as $field => $items) {
            $suffix = Str::after($field, $name . '_');
            $sections[] = Section::make(Str::headline($suffix))
                ->schema([static::getCheckboxListFormComponent($field, $items, false)])
                ->compact()
                ->collapsible()
                ->columnSpan(static::shield()->getSectionColumnSpan());
        }

        return $sections;
    }

    public static function shield(): FilamentShieldPlugin
    {
        return FilamentShieldPlugin::get();
    }

    private static function customModuleLabel(string $module): string
    {
        return match ($module) {
            'acct' => 'Accounting',
            'ai' => 'AI',
            'cms' => 'CMS',
            'comms' => 'Communications',
            'crm' => 'CRM',
            'hrm' => 'Human Resources',
            'iam' => 'Identity and Access',
            'incore' => 'Insurance Core',
            'inhealth' => 'Health Insurance',
            'inlife' => 'Life Insurance',
            'inmotor' => 'Motor Insurance',
            'insme' => 'SME Insurance',
            default => Str::headline($module),
        };
    }

    /** @return array<string, array{resource:string,model:string,fqcn:string}> */
    private static function panelResourceEntities(): array
    {
        $panel = Filament::getCurrentOrDefaultPanel();

        if ($panel === null) {
            return [];
        }
        $entities = [];

        foreach ($panel->getResources() as $resource) {
            if (in_array($resource, (array) config('filament-shield.resources.exclude', []), true)) {
                continue;
            }

            // A resource with custom-only access is controlled by the manifest's
            // required abilities, not by Shield's default CRUD permission names.
            // Showing fabricated CRUD checkboxes would imply grants which the
            // permission generator deliberately never creates.
            if (app(ShieldPermissionCatalogue::class)->usesCustomAccess($resource, 'resources')) {
                continue;
            }

            $identifier = app(PermissionIdentifier::class)->forResource($resource);

            if (isset($entities[$identifier]) && $entities[$identifier]['fqcn'] !== $resource) {
                throw new LogicException("Shield permission identifier collision: {$identifier}");
            }
            $entities[$identifier] = [
                'resource' => $identifier,
                'model' => class_basename($resource::getModel()),
                'fqcn' => $resource,
            ];
        }
        ksort($entities);

        return $entities;
    }

    /** @return array<string, array<string,mixed>> */
    private static function panelPageEntities(): array
    {
        $registered = Filament::getCurrentOrDefaultPanel()?->getPages() ?? [];
        $excluded = (array) config('filament-shield.pages.exclude', []);
        $prefix = (string) config('filament-shield.pages.prefix', 'page');
        $entities = [];

        foreach ($registered as $page) {
            if ($page === Dashboard::class || in_array($page, $excluded, true)) {
                continue;
            }

            // Custom-only page aliases (such as the Developer inspector) reuse
            // declared abilities. They must not generate page_ClassName grants.
            if (app(ShieldPermissionCatalogue::class)->usesCustomAccess($page, 'pages')) {
                continue;
            }

            $definition = app(ShieldPermissionCatalogue::class)->definition($page, 'pages');
            $permission = $definition !== null
                ? (app(ShieldPermissionCatalogue::class)->names($definition)[0] ?? null)
                : $prefix . '_' . class_basename($page);

            if ($permission === null) {
                continue;
            }
            $entities[$permission] = ['class' => $page, 'permission' => $permission];
        }

        return $entities;
    }

    /** @return array<string, array<string,mixed>> */
    private static function panelWidgetEntities(): array
    {
        $registered = collect(Filament::getCurrentOrDefaultPanel()?->getWidgets() ?? [])
            ->map(static fn ($widget): string => $widget instanceof WidgetConfiguration ? $widget->widget : $widget)
            ->all();
        $excluded = (array) config('filament-shield.widgets.exclude', []);
        $prefix = (string) config('filament-shield.widgets.prefix', 'widget');
        $entities = [];

        foreach ($registered as $widget) {
            if (in_array($widget, $excluded, true)) {
                continue;
            }

            if (app(ShieldPermissionCatalogue::class)->usesCustomAccess($widget, 'widgets')) {
                continue;
            }

            $definition = app(ShieldPermissionCatalogue::class)->definition($widget, 'widgets');
            $permission = $definition !== null
                ? (app(ShieldPermissionCatalogue::class)->names($definition)[0] ?? null)
                : $prefix . '_' . class_basename($widget);

            if ($permission === null) {
                continue;
            }

            // Shield grants a widget basename permission, not a module-specific
            // permission. Preserve one checkbox and track all registered
            // widget classes sharing it in the current panel.
            if (! isset($entities[$permission])) {
                $entities[$permission] = [
                    'class' => $widget,
                    'classes' => [$widget],
                    'permission' => $permission,
                ];
            } elseif (! in_array($widget, $entities[$permission]['classes'], true)) {
                $entities[$permission]['classes'][] = $widget;
            }
        }

        return $entities;
    }

    /**
     * Cache allowlisted permission names within the *current request only*.
     * No cross-request or tenant-scoped persistent permission caches are used.
     *
     * @return array<string, true>
     */
    private static function delegablePermissionSet(): array
    {
        $panel = Filament::getCurrentOrDefaultPanel();
        $guard = UserContext::guard();
        $actor = auth($guard)->user();

        if ($panel === null || $panel->getAuthGuard() !== $guard || $actor === null) {
            return [];
        }

        $identity = implode('|', [
            $panel->getId(),
            $guard,
            $actor::class,
            (string) $actor->getAuthIdentifier(),
            tenancy()->initialized ? (string) tenant()->getTenantKey() : 'central',
        ]);
        $attribute = 'iam.role.delegable.' . hash('sha256', $identity);
        $request = request();
        $cached = $request->attributes->get($attribute);

        if (is_array($cached)) {
            return $cached;
        }

        $valid = array_fill_keys(app(GrantManager::class)->validPermissions(), true);
        $delegable = [];

        foreach (static::panelPermissionNames() as $permission) {
            if (isset($valid[$permission]) && $actor->can($permission)) {
                $delegable[$permission] = true;
            }
        }

        $request->attributes->set($attribute, $delegable);

        return $delegable;
    }

    /** @return array<string, array<string, string>> */
    private static function groupedCheckboxOptions(string $name, array $options): array
    {
        $config = Config::get("iam.role_permission_grouping.{$name}", [
            'enabled' => false,
            'type' => 'end',
            'groups' => [],
        ]);

        if (! ($config['enabled'] ?? false) || ! ($config['groups'] ?? [])) {
            return [$name => $options];
        }

        $grouped = array_fill_keys($config['groups'], []);
        $grouped['General'] = [];

        foreach ($options as $key => $label) {
            $labelLower = strtolower($label);
            $matched = false;

            foreach ($config['groups'] as $group) {
                $groupLower = strtolower($group);
                $match = match ($config['type'] ?? 'end') {
                    'start' => Str::startsWith($labelLower, $groupLower),
                    'contains' => Str::contains($labelLower, $groupLower),
                    default => Str::endsWith($labelLower, $groupLower),
                };

                if ($match) {
                    $grouped[$group][$key] = $label;
                    $matched = true;

                    break;
                }
            }

            if (! $matched) {
                $grouped['General'][$key] = $label;
            }
        }

        $fields = [];

        foreach ($grouped as $group => $items) {
            if ($items !== []) {
                $fields[$name . '_' . Str::slug($group)] = $items;
            }
        }

        return $fields;
    }
}
