<?php

declare(strict_types=1);

namespace Modules\Developer\Filament\Central\Pages;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ExportAction;
use Filament\Actions\Exports\Enums\ExportFormat;
use Filament\Facades\Filament;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Modules\Developer\Enums\OperationalStatusEnum;
use Modules\Developer\Filament\Exports\ComplianceFindingExporter;
use Modules\Developer\Models\ComplianceFinding;
use Modules\Developer\Models\ComplianceRun;
use Modules\Developer\Services\ComplianceStore;
use Modules\Developer\Services\DeveloperAccess;
use Modules\Filament\Concerns\HasNavigationTitle;
use Modules\Tenant\Services\ModuleFeatureCatalogue;

class ComplianceFindings extends Page implements HasTable
{
    use HasNavigationTitle;
    use InteractsWithTable;

    protected static ?int $navigationSort = 28;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-check';

    protected static ?string $slug = 'compliance-findings';

    protected string $view = 'developer::filament.findings';

    public static function canAccess(): bool
    {
        return Filament::getCurrentOrDefaultPanel()?->getId() === 'central'
            && app(ModuleFeatureCatalogue::class)->disabledClass(static::class, 'page') === null
            && app(DeveloperAccess::class)->allows('view_architecture_compliance');
    }

    public static function getNavigationLabel(): string
    {
        return __('developer::navigations.groups.compliance_finding');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('developer::navigations.groups.engineering');
    }

    public static function table(Table $table): Table
    {
        return $table->query(ComplianceFinding::query())
            ->columns([
                TextColumn::make('severity')
                    ->label(__('developer::labels.severity'))
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => OperationalStatusEnum::labelFor($state))
                    ->color(fn (?string $state): string => OperationalStatusEnum::colorFor($state))
                    ->sortable(),
                TextColumn::make('rule_id')
                    ->label(__('developer::labels.rule'))
                    ->searchable(),
                TextColumn::make('category')
                    ->label(__('developer::labels.category'))
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('module')
                    ->label(__('developer::labels.module'))
                    ->searchable(),
                TextColumn::make('file')
                    ->label(__('developer::labels.file'))
                    ->limit(60)
                    ->tooltip(fn (ComplianceFinding $record): string => $record->file),
                TextColumn::make('reason')
                    ->label(__('developer::labels.reason'))
                    ->limit(90)
                    ->wrap(),
                TextColumn::make('status')
                    ->label(__('developer::labels.status'))
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => OperationalStatusEnum::labelFor($state))
                    ->color(fn (?string $state): string => OperationalStatusEnum::colorFor($state))
                    ->sortable(),
                TextColumn::make('owner')
                    ->label(__('developer::labels.owner'))
                    ->searchable(),
                TextColumn::make('last_seen_at')
                    ->label(__('developer::labels.last_seen_at'))
                    ->dateTime()
                    ->sortable(),
                TextColumn::make('first_seen_at')
                    ->label(__('developer::labels.first_seen_at'))
                    ->dateTime()
                    ->toggleable(),
                TextColumn::make('source_hash')
                    ->label(__('developer::labels.source_hash'))
                    ->limit(12)
                    ->toggleable(),
                TextColumn::make('exception_reason')
                    ->label(__('developer::labels.exception_reason'))
                    ->limit(60)
                    ->wrap()
                    ->toggleable(),
                TextColumn::make('exception_expires_at')
                    ->label(__('developer::labels.exception_expires_at'))
                    ->dateTime()
                    ->color(fn (ComplianceFinding $record): string => $record->exception_expires_at?->isPast() ? 'danger' : 'gray'),
            ])
            ->filters([
                SelectFilter::make('severity')
                    ->label(__('developer::labels.severity'))
                    ->options([
                        'CRITICAL' => __('developer::labels.compliance_finding_critical'),
                        'ERROR' => __('developer::labels.compliance_finding_error'),
                        'WARNING' => __('developer::labels.compliance_finding_warning'),
                        'IMPROVEMENT' => __('developer::labels.compliance_finding_improvement'),
                        'INFO' => __('developer::labels.compliance_finding_info'),
                    ]),
                SelectFilter::make('status')
                    ->label(__('developer::labels.status'))
                    ->options(collect(['open', 'acknowledged', 'in_progress', 'resolved', 'accepted_exception', 'regression'])
                        ->mapWithKeys(fn (string $value): array => [$value => OperationalStatusEnum::labelFor($value)])
                        ->all()),
            ])
            ->recordActions([
                Action::make('evidence_modal')
                    ->label(__('developer::actions.evidence'))
                    ->icon('heroicon-o-document-magnifying-glass')
                    ->modalHeading(__('developer::actions.evidence_modal.heading'))
                    ->modalSubmitAction(false)
                    ->modalContent(fn (ComplianceFinding $record) => view('developer::filament.finding-evidence', [
                        'finding' => $record,
                        'run' => ComplianceRun::query()
                            ->where('source_hash', $record->source_hash)
                            ->latest('id')
                            ->first(),
                        'reviews' => $record
                            ->getConnection()
                            ->table('compliance_reviews')
                            ->where('finding_id', $record->id)
                            ->latest('id')
                            ->limit(20)
                            ->get(),
                        'reportUrl' => ArchitectureCompliance::getUrl(),
                    ])),
                Action::make('transition_modal')
                    ->label(__('developer::actions.transition'))
                    ->schema([
                        Select::make('status')
                            ->label(__('developer::labels.status'))
                            ->options(collect(['open', 'acknowledged', 'in_progress', 'resolved', 'accepted_exception', 'regression'])
                                ->mapWithKeys(fn (string $value): array => [$value => OperationalStatusEnum::labelFor($value)])
                                ->all())
                            ->required(),
                        TextInput::make('owner')
                            ->label(__('developer::labels.owner'))
                            ->required()
                            ->maxLength(191),
                        Textarea::make('reason')
                            ->label(__('developer::labels.reason'))
                            ->required()
                            ->minLength(15)
                            ->maxLength(5000),
                        DateTimePicker::make('expires')
                            ->label(__('developer::labels.expires'))
                            ->helperText(__('developer::messages.expires_helper_text')),
                    ])
                    ->fillForm(fn (ComplianceFinding $record): array => ['status' => $record->status, 'owner' => $record->owner])
                    ->action(fn (ComplianceFinding $record, array $data) => app(ComplianceStore::class)->transition($record, $data['status'], $data['reason'], $data['owner'], $data['expires'] ?? null))
                    ->visible(fn (): bool => app(DeveloperAccess::class)->allows('manage_architecture_findings')),
            ])
            ->defaultSort('last_seen_at', 'desc')
            ->headerActions([
                ExportAction::make('export')
                    ->label(__('developer::actions.export_findings'))
                    ->icon('heroicon-o-arrow-down-tray')
                    ->exporter(ComplianceFindingExporter::class)
                    ->formats([ExportFormat::Csv, ExportFormat::Xlsx])
                    ->fileDisk('local')
                    ->maxRows(50000)
                    ->authorize(fn (): bool => app(DeveloperAccess::class)->allows('view_architecture_compliance'))
                    ->visible(fn (): bool => app(DeveloperAccess::class)->allows('view_architecture_compliance')),
            ])
            ->toolbarActions([]);
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    public function hydrate(): void
    {
        abort_unless(static::canAccess(), 403);
    }
}
