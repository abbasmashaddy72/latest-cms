<?php

declare(strict_types=1);

namespace Modules\Developer\Filament\Central\Resources;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\URL;
use Modules\Developer\Enums\OperationalStatusEnum;
use Modules\Developer\Filament\Central\Resources\IssueResource\Pages\ListIssues;
use Modules\Developer\Filament\Central\Resources\IssueResource\Pages\ViewIssue;
use Modules\Developer\Models\Issue;
use Modules\Developer\Services\DeveloperAccess;
use Modules\Developer\Services\IssueActions;
use Modules\Developer\Services\IssueAnalysisAvailability;
use Modules\Developer\Services\IssueReport;
use Modules\Developer\Support\IssueDisplay;
use Modules\Filament\Resources\AuthorizedResource;

class IssueResource extends AuthorizedResource
{
    protected static ?int $navigationSort = 31;

    protected static ?string $model = Issue::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-exclamation-triangle';

    public static function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['latestAnalysisRequest', 'tenant']))
            ->defaultSort('last_seen_at', 'desc')
            ->columns([
                TextColumn::make('kind')
                    ->label(__('developer::labels.kind'))
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => IssueDisplay::kind($state))
                    ->color(fn (?string $state): string => IssueDisplay::kindColor($state))
                    ->sortable(),
                TextColumn::make('severity')
                    ->label(__('developer::labels.severity'))
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => OperationalStatusEnum::labelFor($state))
                    ->color(fn (?string $state): string => OperationalStatusEnum::colorFor($state)),
                TextColumn::make('latestAnalysisRequest.status')
                    ->label(__('developer::labels.issue.analysis_status'))
                    ->placeholder(__('developer::labels.issue.not_requested'))
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => OperationalStatusEnum::labelFor($state))
                    ->color(fn (?string $state): string => OperationalStatusEnum::colorFor($state)),
                TextColumn::make('module')
                    ->label(__('developer::labels.module'))
                    ->badge()
                    ->color('gray')
                    ->formatStateUsing(fn (?string $state): string => IssueDisplay::module($state))
                    ->limit(32)
                    ->tooltip(fn (?string $state): string => IssueDisplay::module($state))
                    ->searchable(),
                TextColumn::make('operation')
                    ->label(__('developer::labels.operation'))
                    ->searchable()
                    ->limit(60),
                TextColumn::make('tenant.company_name')
                    ->label(__('developer::labels.issue_tenant_company'))
                    ->placeholder(__('developer::labels.issue_central_unknown'))
                    ->searchable(false)
                    ->toggleable(),
                TextColumn::make('tenant_key')
                    ->label(__('developer::labels.tenant_key'))
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('release')
                    ->label(__('developer::labels.release'))
                    ->limit(15),
                TextColumn::make('status')
                    ->label(__('developer::labels.status'))
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => OperationalStatusEnum::labelFor($state))
                    ->color(fn (?string $state): string => OperationalStatusEnum::colorFor($state)),
                TextColumn::make('occurrences')
                    ->label(__('developer::labels.occurrences'))
                    ->numeric()
                    ->sortable(),
                TextColumn::make('last_seen_at')
                    ->label(__('developer::labels.last_seen_at'))
                    ->dateTime()
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('preset')
                    ->label(__('developer::labels.issue_filters.preset'))
                    ->options([
                        'critical' => __('developer::labels.issue_filters.presets.critical'),
                        'high_severity' => __('developer::labels.issue_filters.presets.high_severity'),
                        'unresolved' => __('developer::labels.issue_filters.presets.unresolved'),
                        'resolved' => __('developer::labels.issue_filters.presets.resolved'),
                        'recent_errors' => __('developer::labels.issue_filters.presets.recent_errors'),
                        'performance' => __('developer::labels.issue_filters.presets.performance'),
                        'security' => __('developer::labels.issue_filters.presets.security'),
                        'regressions' => __('developer::labels.issue_filters.presets.regressions'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $preset = $data['value'] ?? null;

                        if (! is_string($preset) || $preset === '') {
                            return $query;
                        }

                        return match ($preset) {
                            'critical' => $query->whereIn('severity', ['critical', 'alert', 'emergency']),
                            'high_severity' => $query->whereIn('severity', ['critical', 'alert', 'emergency', 'error']),
                            'unresolved' => $query->whereNotIn('status', ['fixed', 'ignored']),
                            'resolved' => $query->where('status', 'fixed'),
                            'recent_errors' => $query->whereIn('severity', ['critical', 'alert', 'emergency', 'error'])
                                ->where('last_seen_at', '>=', now()->subDay()),
                            'performance' => $query->where('kind', 'performance'),
                            'security' => $query->whereIn('kind', ['permissions', 'security', 'firewall']),
                            'regressions' => $query->where('status', 'regression'),
                            default => $query,
                        };
                    }),
                SelectFilter::make('severity')
                    ->label(__('developer::labels.severity'))
                    ->options([
                        'debug' => __('developer::labels.issue_debug_label'),
                        'warning' => __('developer::labels.compliance_finding_warning'),
                        'error' => __('developer::labels.compliance_finding_error'),
                        'critical' => __('developer::labels.compliance_finding_critical'),
                    ]),
                Filter::make('correlation')
                    ->label(__('developer::labels.correlation'))
                    ->schema([
                        TextInput::make('request_key')
                            ->label(__('developer::labels.request_key'))
                            ->maxLength(191),
                        TextInput::make('job_key')
                            ->label(__('developer::labels.job_key'))
                            ->maxLength(191),
                        TextInput::make('tenant_key')
                            ->label(__('developer::labels.tenant_key'))
                            ->maxLength(191),
                        TextInput::make('release')
                            ->label(__('developer::labels.release'))
                            ->maxLength(191),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        app(DeveloperAccess::class)->authorize();

                        foreach (['request_key', 'job_key', 'tenant_key', 'release'] as $field) {
                            if (is_string($data[$field] ?? null) && $data[$field] !== '') {
                                $value = mb_substr($data[$field], 0, 191);

                                if ($field === 'request_key') {
                                    $query->correlatedTo($value);
                                } elseif ($field === 'tenant_key' && $value === 'central') {
                                    $query->whereNull('tenant_key');
                                } else {
                                    $query->where($field, $value);
                                }
                            }
                        }

                        return $query;
                    }),
                SelectFilter::make('status')
                    ->label(__('developer::labels.status'))
                    ->options(collect([
                        'open',
                        'acknowledged',
                        'escalated',
                        'investigating',
                        'fix_proposed',
                        'fixed',
                        'ignored',
                        'regression',
                    ])->mapWithKeys(fn (string $value): array => [$value => OperationalStatusEnum::labelFor($value)])->all()),
                SelectFilter::make('kind')
                    ->label(__('developer::labels.kind'))
                    ->options(fn (): array => IssueDisplay::kindsFrom(Issue::query()
                        ->distinct()
                        ->orderBy('kind')
                        ->pluck('kind'))),
            ])
            ->recordActions([
                ViewAction::make()->icon('heroicon-o-eye'),
                static::localErrorAction(),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('developer::labels.issue_incident_overview'))
                ->icon('heroicon-o-information-circle')
                ->columns([
                    'default' => 1,
                    'md' => 2,
                    'xl' => 3,
                ])
                ->schema([
                    TextEntry::make('module')
                        ->label(__('developer::labels.module'))
                        ->badge()
                        ->color('gray')
                        ->formatStateUsing(fn (?string $state): string => IssueDisplay::module($state)),
                    TextEntry::make('kind')
                        ->label(__('developer::labels.kind'))
                        ->badge()
                        ->formatStateUsing(fn (?string $state): string => IssueDisplay::kind($state))
                        ->color(fn (?string $state): string => IssueDisplay::kindColor($state)),
                    TextEntry::make('operation')
                        ->label(__('developer::labels.operation'))
                        ->columnSpanFull()
                        ->extraAttributes(['class' => 'min-w-0 break-all']),
                    TextEntry::make('status')
                        ->label(__('developer::labels.status'))
                        ->badge()
                        ->formatStateUsing(fn (?string $state): string => OperationalStatusEnum::labelFor($state))
                        ->color(fn (?string $state): string => OperationalStatusEnum::colorFor($state)),
                    TextEntry::make('severity')
                        ->label(__('developer::labels.severity'))
                        ->badge()
                        ->formatStateUsing(fn (?string $state): string => OperationalStatusEnum::labelFor($state))
                        ->color(fn (?string $state): string => OperationalStatusEnum::colorFor($state)),
                    TextEntry::make('occurrences')->label(__('developer::labels.occurrences')),
                    TextEntry::make('last_seen_at')
                        ->label(__('developer::labels.last_seen_at'))
                        ->dateTime(),
                ]),
            Section::make(__('developer::labels.issue_tenant_context'))
                ->icon('heroicon-o-building-office-2')
                ->columns([
                    'default' => 1,
                    'md' => 2,
                    'xl' => 3,
                ])
                ->schema([
                    TextEntry::make('tenant.company_name')
                        ->label(__('developer::labels.issue_company_label'))
                        ->placeholder(__('developer::labels.issue_tenant_unavailable')),
                    TextEntry::make('tenant_key')
                        ->label(__('developer::labels.issue_tenant_id'))
                        ->placeholder(__('developer::labels.issue_central_label')),
                    TextEntry::make('tenant.is_active')
                        ->label(__('developer::labels.issue_tenant_status'))
                        ->formatStateUsing(fn ($state): string => $state ? __('developer::labels.issue_active_label') : __('developer::labels.issue_inactive_label'))
                        ->badge()
                        ->color(fn ($state): string => $state ? 'success' : 'warning')
                        ->placeholder(__('developer::labels.issue_unknown_label')),
                    TextEntry::make('tenant.provisioning_status')
                        ->label(__('developer::labels.issue_provisioning_label'))
                        ->badge()
                        ->formatStateUsing(fn (?string $state): string => OperationalStatusEnum::labelFor($state))
                        ->color(fn (?string $state): string => OperationalStatusEnum::colorFor($state))
                        ->placeholder(__('developer::labels.issue_unknown_label')),
                    TextEntry::make('tenant_domains')
                        ->label(__('developer::labels.issue_domains_label'))
                        ->state(fn (Issue $record): array => $record->tenant?->domains()
                            ->limit(5)
                            ->pluck('domain')
                            ->all() ?? [])
                        ->listWithLineBreaks()
                        ->placeholder(__('developer::labels.issue_no_domains')),
                ])
                ->visible(fn (Issue $record): bool => $record->tenant_key !== null),
            Section::make(__('developer::labels.evidence'))
                ->collapsible()
                ->icon('heroicon-o-document-magnifying-glass')
                ->schema([
                    Actions::make([static::localErrorAction()]),
                    ViewEntry::make('evidence')
                        ->hiddenLabel()
                        ->view('developer::filament.issue-evidence')
                        ->default([])
                        ->state(fn (Issue $record): array => (array) $record->evidence),
                ]),
            Section::make(__('developer::labels.issue_email_delivery'))
                ->collapsible()
                ->icon('heroicon-o-envelope')
                ->schema([
                    ViewEntry::make('delivery_history')
                        ->hiddenLabel()
                        ->view('developer::filament.issue-deliveries')
                        ->default([])
                        ->state(fn (Issue $record): array => app(IssueReport::class)->data($record)['deliveries']->all()),
                    Actions::make([ViewIssue::reviewDeliveryAction()]),
                ]),
            Section::make(__('developer::labels.solution'))
                ->icon('heroicon-o-wrench-screwdriver')
                ->schema([
                    TextEntry::make('solution')
                        ->hiddenLabel()
                        ->state(fn (Issue $record): array => app(IssueActions::class)->explanation($record)['solution'])
                        ->listWithLineBreaks(),
                    Actions::make([ViewIssue::remediateAction()]),
                ]),
            Section::make(__('developer::labels.issue.analysis_report'))
                ->collapsible()
                ->icon('heroicon-o-beaker')
                ->schema([
                    TextEntry::make('ai_readiness')
                        ->label(__('developer::labels.issue.analysis_readiness'))
                        ->state(fn (): string => IssueAnalysisAvailability::description(app(IssueAnalysisAvailability::class)->failureCode()))
                        ->badge()
                        ->color(fn (): string => app(IssueAnalysisAvailability::class)->available() ? 'success' : 'warning'),
                    ViewEntry::make('analysis_report')
                        ->hiddenLabel()
                        ->view('developer::filament.issue-analysis')
                        ->default([])
                        ->state(fn (Issue $record): array => app(IssueReport::class)->data($record)),
                    Actions::make([
                        ViewIssue::analyzeAction(),
                        ViewIssue::reviewAnalysisAction(),
                    ]),
                ]),
            Section::make(__('developer::labels.activity_and_occurrences'))
                ->icon('heroicon-o-clock')
                ->collapsible()
                ->schema([
                    ViewEntry::make('remediation_history')
                        ->label(__('developer::labels.remediation_history'))
                        ->view('developer::filament.issue-history')
                        ->default([])
                        ->state(fn (Issue $record): array => $record
                            ->getConnection()
                            ->table('issue_events')
                            ->where('developer_issue_id', $record->id)
                            ->latest('id')
                            ->limit(20)
                            ->get(['state', 'reason', 'commit_reference', 'created_at'])
                            ->map(fn ($event): array => (array) $event)
                            ->all()),
                    ViewEntry::make('recent_occurrences')
                        ->label(__('developer::labels.recent_occurrences'))
                        ->view('developer::filament.issue-history')
                        ->default([])
                        ->state(fn (Issue $record): array => $record
                            ->getConnection()
                            ->table('issue_occurrences')
                            ->where('developer_issue_id', $record->id)
                            ->latest('id')
                            ->limit(20)
                            ->get(['id', 'release', 'request_key', 'job_key', 'created_at'])
                            ->map(fn ($occurrence): array => [
                                'release' => $occurrence->release,
                                'request_key' => $occurrence->request_key,
                                'job_key' => $occurrence->job_key,
                                'created_at' => $occurrence->created_at,
                                ...(app()->isLocal() ? ['local_error_url' => URL::signedRoute('developer.local-issue', [
                                    'issue' => $record->getKey(),
                                    'occurrence' => $occurrence->id,
                                ], absolute: false)] : []),
                            ])->all()),
                ]),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListIssues::route('/'), 'view' => ViewIssue::route('/{record}')];
    }

    public static function getNavigationLabel(): string
    {
        return __('developer::navigations.labels.incidents_performance');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('developer::navigations.groups.engineering');
    }

    private static function localErrorAction(): Action
    {
        return Action::make('open_local_error')
            ->label(__('developer::actions.open_local_error'))
            ->icon('heroicon-o-arrow-top-right-on-square')
            ->visible(fn (): bool => app()->isLocal() && ! tenancy()->initialized)
            ->url(fn (Issue $record): string => URL::signedRoute('developer.local-issue', ['issue' => $record->getKey()], absolute: false), shouldOpenInNewTab: true);
    }
}
