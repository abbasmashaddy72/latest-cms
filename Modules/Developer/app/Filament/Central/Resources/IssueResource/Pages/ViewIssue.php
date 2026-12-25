<?php

declare(strict_types=1);

namespace Modules\Developer\Filament\Central\Resources\IssueResource\Pages;

use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Schemas\Components\Fieldset;
use Modules\Developer\Filament\Central\Resources\IssueResource;
use Modules\Developer\Models\Issue;
use Modules\Developer\Services\DeveloperAccess;
use Modules\Developer\Services\IssueActions;
use Modules\Developer\Services\IssueAnalysisAvailability;

class ViewIssue extends ViewRecord
{
    protected static string $resource = IssueResource::class;

    // Infolist actions appear next to the evidence they operate on rather than
    // in an overcrowded page header or the incidents table.
    public static function reviewDeliveryAction(): Action
    {
        return Action::make('review_delivery_modal')
            ->icon('heroicon-o-envelope-open')
            ->color('warning')
            ->label(__('developer::actions.issue.review_delivery'))
            ->modalDescription(__('developer::actions.issue.review_delivery_help'))
            ->schema([
                Select::make('delivery_id')
                    ->label(__('developer::labels.issue.deliveries'))
                    ->options(fn (Issue $record): array => $record
                        ->getConnection()
                        ->table('issue_deliveries')
                        ->where('developer_issue_id', $record->id)
                        ->where('status', 'delivery_uncertain')
                        ->latest('id')
                        ->limit(50)
                        ->pluck('event', 'id')
                        ->all())
                    ->required(),
                Select::make('disposition')
                    ->label(__('developer::labels.disposition'))
                    ->options([
                        'confirm_sent' => __('developer::labels.issue.confirm_sent'),
                        'retry' => __('developer::labels.issue.retry_delivery'),
                    ])->required(),
                Textarea::make('reason')
                    ->label(__('developer::labels.reason'))
                    ->minLength(15)
                    ->maxLength(1000)
                    ->required(),
            ])
            ->visible(fn (): bool => app(DeveloperAccess::class)->allows('manage_developer_issues'))
            ->action(fn (Issue $record, array $data) => app(IssueActions::class)->reviewDelivery($record, (int) $data['delivery_id'], $data['disposition'], $data['reason']));
    }

    public static function reviewAnalysisAction(): Action
    {
        return Action::make('review_analysis_modal')
            ->icon('heroicon-o-clipboard-document-check')
            ->color('info')
            ->label(__('developer::actions.review_analysis'))
            ->schema([
                Select::make('analysis_id')
                    ->label(__('developer::labels.analysis'))
                    ->options(fn (Issue $record): array => $record
                        ->getConnection()
                        ->table('issue_analyses')
                        ->where('developer_issue_id', $record->id)
                        ->where('status', 'review_required')
                        ->orderByDesc('id')
                        ->limit(50)
                        ->get(['id', 'status', 'created_at'])
                        ->mapWithKeys(fn ($analysis): array => [$analysis->id => sprintf('#%d — %s — %s', $analysis->id, $analysis->status, $analysis->created_at)])
                        ->all())
                    ->helperText(__('developer::messages.analysis_helper_text'))
                    ->required(),
                Select::make('disposition')
                    ->label(__('developer::labels.disposition'))
                    ->options([
                        'accepted_for_testing' => __('developer::labels.accept_for_isolated_testing'),
                        'rejected' => __('developer::labels.view_issue_reject'),
                        'superseded' => __('developer::labels.view_issue_supersede'),
                    ])->required(),
                Textarea::make('reason')
                    ->label(__('developer::labels.reason'))
                    ->minLength(15)
                    ->maxLength(5000)
                    ->required(),
            ])
            ->visible(fn (): bool => app(DeveloperAccess::class)->allows('manage_developer_issues'))
            ->action(fn (Issue $record, array $data) => app(IssueActions::class)->reviewAnalysis($record, (int) $data['analysis_id'], $data['disposition'], $data['reason']));
    }

    public static function remediateAction(): Action
    {
        return Action::make('resolve_drawer')
            ->icon('heroicon-o-wrench-screwdriver')
            ->color('warning')
            ->label(__('developer::actions.resolve'))
            ->modalDescription(__('developer::actions.resolve_modal.description'))
            ->schema([
                Select::make('status')
                    ->label(__('developer::labels.status'))
                    ->options([
                        'acknowledged' => __('developer::labels.view_issue_acknowledged'),
                        'escalated' => __('developer::labels.view_issue_escalated'),
                        'investigating' => __('developer::labels.view_issue_investigating'),
                        'fix_proposed' => __('developer::labels.view_fix_proposed'),
                        'fixed' => __('developer::labels.view_issue_fixed'),
                        'ignored' => __('developer::labels.view_issue_ignored'),
                        'regression' => __('developer::labels.view_issue_regression'),
                    ])->required(),
                Textarea::make('reason')
                    ->label(__('developer::labels.reason'))
                    ->minLength(15)
                    ->maxLength(5000)
                    ->helperText(__('developer::messages.reason_helper_text'))
                    ->required(),
                TextInput::make('commit')
                    ->label(__('developer::labels.commit'))
                    ->maxLength(191)
                    ->helperText(__('developer::messages.commit_helper_text')),
                Fieldset::make('measured_before_after')
                    ->label(__('developer::labels.fieldsets.measured_before_after.title'))
                    ->schema([
                        TextInput::make('before.duration_ms')
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(1000000000000)
                            ->label(__('developer::labels.duration_ms')),
                        TextInput::make('after.duration_ms')
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(1000000000000)
                            ->label(__('developer::labels.duration_ms')),
                        TextInput::make('before.query_count')
                            ->integer()
                            ->minValue(0)
                            ->maxValue(1000000000000)
                            ->label(__('developer::labels.query_count')),
                        TextInput::make('after.query_count')
                            ->integer()
                            ->minValue(0)
                            ->maxValue(1000000000000)
                            ->label(__('developer::labels.query_count')),
                        TextInput::make('before.peak_memory_bytes')
                            ->integer()
                            ->minValue(0)
                            ->maxValue(1000000000000)
                            ->label(__('developer::labels.peak_memory_bytes')),
                        TextInput::make('after.peak_memory_bytes')
                            ->integer()
                            ->minValue(0)
                            ->maxValue(1000000000000)
                            ->label(__('developer::labels.peak_memory_bytes')),
                    ])
                    ->columns([
                        'default' => 1,
                        'lg' => 2,
                    ]),
                Select::make('ai_analysis_id')
                    ->label(__('developer::labels.ai_analysis'))
                    ->options(fn (Issue $record): array => $record
                        ->getConnection()
                        ->table('issue_analyses')
                        ->where('developer_issue_id', $record->id)
                        ->latest('id')
                        ->limit(50)
                        ->pluck('status', 'id')
                        ->mapWithKeys(fn ($status, $id): array => [$id => '#' . $id . ' — ' . $status])
                        ->all()),
            ])
            ->visible(fn (): bool => app(DeveloperAccess::class)->allows('manage_developer_issues'))
            ->action(fn (Issue $record, array $data) => app(IssueActions::class)->transition($record, $data['status'], $data['reason'], $data['commit'] ?? null, array_intersect_key($data, array_flip(['before', 'after', 'ai_analysis_id']))));
    }

    public static function analyzeAction(): Action
    {
        return Action::make('analyze_modal')
            ->icon('heroicon-o-beaker')
            ->color('primary')
            ->label(__('developer::actions.analyze'))
            ->requiresConfirmation()
            ->visible(fn (): bool => app(DeveloperAccess::class)->allows('analyze_developer_issue'))
            ->disabled(fn (): bool => ! app(IssueAnalysisAvailability::class)->available())
            ->tooltip(fn (): string => IssueAnalysisAvailability::description(app(IssueAnalysisAvailability::class)->failureCode()))
            ->action(function (Issue $record): void {
                $result = app(IssueActions::class)->analyze($record);
                Notification::make()
                    ->title(__('developer::notifications.analysis_requested.title'))
                    ->body($result['reason'] ?? __('developer::notifications.analysis_requested.description'))
                    ->send();
            });
    }
}
