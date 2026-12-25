<?php

declare(strict_types=1);

namespace Modules\Developer\Filament\Central\Pages;

use BackedEnum;
use BezhanSalleh\FilamentShield\Traits\HasPageShield;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Filament\Resources\Concerns\HasTabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Pagination\LengthAwarePaginator;
use Modules\Base\Modules\ModuleRegistry;
use Modules\Developer\Models\ScheduleExecution;
use Modules\Developer\Services\DeveloperAccess;
use Modules\Developer\Services\ScheduleCatalog;
use Modules\Filament\Concerns\HasNavigationTitle;

class ScheduleMonitor extends Page implements HasTable
{
    use HasNavigationTitle;
    use HasPageShield {
        canAccess as private shieldCanAccess;
    }
    use HasTabs {
        updatedActiveTab as private updateNativeActiveTab;
    }
    use InteractsWithTable {
        updatedTableFilters as private updateNativeTableFilters;
    }

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-calendar-days';

    protected string $view = 'developer::filament.schedule-monitor';

    public static function getNavigationLabel(): string
    {
        return __('developer::navigations.labels.schedules');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('developer::navigations.groups.engineering');
    }

    public static function canAccess(): bool
    {
        return Filament::auth()->check() && self::shieldCanAccess() && app(DeveloperAccess::class)->allows('view_horizon');
    }

    public function mount(): void
    {
        app(DeveloperAccess::class)->authorize('view_horizon');
        $this->tableFilters ??= [];
        $this->tableDeferredFilters ??= [];
        $this->loadDefaultActiveTab();
        abort_unless(array_key_exists($this->activeTab, $this->getCachedTabs()), 422);
    }

    public function hydrate(): void
    {
        $this->mount();
    }

    public function updatedTableFilters(): void
    {
        $this->mount();
        $this->updateNativeTableFilters();
    }

    public function selectTab(string $tab): void
    {
        $this->mount();
        abort_unless(in_array($tab, ['schedules', 'history', 'commands'], true), 404);
        $this->activeTab = $tab;
        $this->updatedActiveTab();
    }

    public function getTabs(): array
    {
        return [
            'schedules' => Tab::make(__('developer::tabs.schedule_available_schedules'))->icon('heroicon-o-calendar-days'),
            'history' => Tab::make(__('developer::tabs.schedule_execution_history'))->icon('heroicon-o-clock'),
            'commands' => Tab::make(__('developer::tabs.schedule_artisan_commands'))->icon('heroicon-o-command-line'),
        ];
    }

    public function updatedActiveTab(): void
    {
        $this->mount();
        $this->tableSearch = '';
        $this->tableSort = null;
        $this->tableColumnSearches = [];
        $this->updateNativeActiveTab();
        $this->resetTable();
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([$this->getTabsContentComponent()]);
    }

    public function table(Table $table): Table
    {
        return $table->records(function (int|string $page, int|string|null $recordsPerPage, ?string $search, ?string $sortColumn, ?string $sortDirection, ?array $filters): LengthAwarePaginator {
            $this->mount();
            $filters ??= [];
            $page = filter_var($page, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: 1;
            $recordsPerPage = filter_var($recordsPerPage, FILTER_VALIDATE_INT);
            if (! in_array($recordsPerPage, [25, 50, 100], true)) {
                $recordsPerPage = 25;
            }
            if ($this->activeTab === 'history') {
                $query = ScheduleExecution::query()
                    ->with('tenant:id,company_name')
                    ->when($filters['module']['value'] ?? null, fn ($query, $module) => $query->where('module', $module))
                    ->when(
                        $filters['status']['value'] ?? null,
                        fn ($query, $status) => $status === 'stale_running' ? $query->where('status', 'running')->where('started_at', '<', now()->subHours(2)) : $query->where('status', $status)
                    )
                    ->when(filled($search), fn ($query) => $query->where(fn ($query) => $query->where('description', 'like', '%' . $search . '%')->orWhere('module', 'like', '%' . $search . '%')));
                $sort = in_array($sortColumn, ['started_at', 'module', 'status', 'duration_ms'], true) ? $sortColumn : 'started_at';

                return $query->orderBy($sort, $sortDirection === 'asc' ? 'asc' : 'desc')
                    ->paginate($recordsPerPage, ['*'], 'page', $page)
                    ->through(fn ($record): array => [
                        ...$record->toArray(),
                        'name' => $record->description,
                        'tenant_company' => $record->tenant?->getAttribute('company_name') ?? ($record->tenant_id === null ? __('developer::labels.schedule_contexts.central') : __('developer::labels.schedule_contexts.former_tenant')),
                        'kind' => $record->trigger === 'queued' ? 'job' : 'scheduled',
                        'status' => $record->status === 'running' && $record->started_at->lt(now()->subHours(2)) ? 'stale_running' : $record->status,
                    ]);
            }
            $catalog = app(ScheduleCatalog::class);
            $rows = collect($this->activeTab === 'commands' ? $catalog->commands() : $catalog->registered())
                ->map(fn (array $row): array => [
                    ...$row,
                    'id' => $row['key'] ?? $row['name'],
                    'status' => $row['last_status'] ?? 'registered',
                ]);
            foreach (['module', 'kind', 'status'] as $field) {
                if (filled($value = $filters[$field]['value'] ?? null)) {
                    $rows = $rows->where($field, $value);
                }
            }
            if (filled($search)) {
                $rows = $rows->filter(fn (array $row): bool => str_contains(mb_strtolower(implode(' ', array_filter($row, 'is_scalar'))), mb_strtolower($search)));
            }
            $sort = in_array($sortColumn, ['name', 'module', 'kind', 'expression', 'next_run', 'status'], true) ? $sortColumn : 'name';
            $rows = $rows->sortBy($sort, SORT_REGULAR, $sortDirection === 'desc');

            return new LengthAwarePaginator($rows->forPage($page, $recordsPerPage)->all(), $rows->count(), $recordsPerPage, $page);
        })->searchable()
            ->poll('30s')
            ->columns([
                TextColumn::make('name')
                    ->label(__('developer::labels.monitor.task_command'))
                    ->wrap()
                    ->sortable(),
                TextColumn::make('module')
                    ->label(__('developer::labels.module'))
                    ->formatStateUsing(fn (string $state): string => $this->moduleLabel($state))
                    ->sortable(),
                TextColumn::make('kind')
                    ->label(__('developer::labels.kind'))
                    ->formatStateUsing(fn (string $state): string => __('developer::labels.schedule_kinds.' . $state))
                    ->badge()
                    ->sortable(),
                TextColumn::make('description')
                    ->label(__('developer::labels.monitor.description'))
                    ->wrap()
                    ->limit(100)
                    ->toggleable()
                    ->visible($this->activeTab !== 'history'),
                TextColumn::make('expression')
                    ->label(__('developer::labels.monitor.cron'))
                    ->visible($this->activeTab === 'schedules'),
                TextColumn::make('timezone')
                    ->label(__('developer::labels.monitor.timezone'))
                    ->visible($this->activeTab === 'schedules')
                    ->toggleable(),
                TextColumn::make('last_run')
                    ->label(__('developer::labels.monitor.last_recorded'))
                    ->visible($this->activeTab === 'schedules')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('last_success')
                    ->label(__('developer::labels.monitor.last_success'))
                    ->visible($this->activeTab === 'schedules')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('next_run')
                    ->label(__('developer::labels.monitor.next_due'))
                    ->visible($this->activeTab === 'schedules'),
                TextColumn::make('status')
                    ->label(__('developer::labels.status'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __('developer::labels.schedule_statuses.' . $state)),
                TextColumn::make('tenant_company')
                    ->label(__('developer::labels.monitor.context'))
                    ->visible($this->activeTab === 'history')
                    ->toggleable(),
                TextColumn::make('trigger')
                    ->label(__('developer::labels.monitor.trigger'))
                    ->formatStateUsing(fn (string $state): string => $state === 'queued' ? __('developer::labels.schedule_triggers.queued') : __('developer::labels.schedule_triggers.scheduled'))
                    ->visible($this->activeTab === 'history')
                    ->toggleable(),
                TextColumn::make('started_at')
                    ->label(__('developer::labels.monitor.started'))
                    ->dateTime()
                    ->sortable()
                    ->visible($this->activeTab === 'history'),
                TextColumn::make('duration_ms')
                    ->label(__('developer::labels.monitor.duration'))
                    ->numeric()
                    ->sortable()
                    ->visible($this->activeTab === 'history'),
                TextColumn::make('exit_code')
                    ->label(__('developer::labels.monitor.exit'))
                    ->visible($this->activeTab === 'history'),
                TextColumn::make('failure_type')
                    ->label(__('developer::labels.monitor.failure_class'))
                    ->visible($this->activeTab === 'history')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('module')
                    ->label(__('developer::labels.module'))
                    ->options(fn (): array => $this->moduleOptions()),
                SelectFilter::make('kind')
                    ->label(__('developer::labels.kind'))
                    ->options(trans('developer::labels.schedule_kinds'))
                    ->visible($this->activeTab !== 'history'),
                SelectFilter::make('status')
                    ->label(__('developer::labels.status'))
                    ->options(trans('developer::labels.schedule_statuses')),
            ])
            ->defaultPaginationPageOption(25)
            ->paginationPageOptions([25, 50, 100])
            ->enforcePaginationPageOptions()
            ->persistSearchInSession();
    }

    public function moduleOptions(): array
    {
        $this->mount();
        $options = [
            'Application' => __('developer::labels.schedule_owners.application'),
            'Framework' => __('developer::labels.schedule_owners.framework'),
        ];
        foreach (app(ModuleRegistry::class)->all() as $module) {
            $options[$module->moduleName] = $module->label;
        }

        return $options;
    }

    protected function moduleLabel(string $value): string
    {
        foreach (app(ModuleRegistry::class)->all() as $module) {
            if ($module->moduleName === $value) {
                return $module->label;
            }
        }

        return match ($value) {
            'Application' => __('developer::labels.schedule_owners.application'),
            'Framework' => __('developer::labels.schedule_owners.framework'),
            default => $value,
        };
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('refresh')
                ->label(__('developer::actions.refresh'))
                ->icon('heroicon-o-arrow-path')
                ->action(fn () => app(DeveloperAccess::class)->authorize('view_horizon')),
        ];
    }
}
