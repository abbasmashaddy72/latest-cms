<?php

declare(strict_types=1);

namespace Modules\Developer\Filament\Central\Pages;

use BackedEnum;
use BezhanSalleh\FilamentShield\Traits\HasPageShield;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Modules\Developer\Jobs\RunArchitectureScan;
use Modules\Developer\Models\ArchitectureScanRequest;
use Modules\Developer\Models\ComplianceRun;
use Modules\Developer\Services\ArchitectureAnalyzer;
use Modules\Developer\Services\ComplianceRetention;
use Modules\Developer\Services\DeveloperAccess;
use Modules\Filament\Concerns\HasNavigationTitle;
use Modules\Tenant\Exceptions\ModuleUnavailable;
use Modules\Tenant\Services\ModuleFeatureCatalogue;

class ArchitectureCompliance extends Page
{
    use HasNavigationTitle;
    use HasPageShield {
        canAccess as private shieldCanAccess;
    }

    protected static ?int $navigationSort = 10;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-check-badge';

    protected string $view = 'developer::filament.compliance';

    public static function canAccess(): bool
    {
        if (app(ModuleFeatureCatalogue::class)->disabledClass(static::class, 'page') !== null) {
            return false;
        }

        if (! Filament::auth()->check() || ! static::shieldCanAccess()) {
            return false;
        }

        return app(DeveloperAccess::class)->allows('view_architecture_compliance');
    }

    public static function getNavigationLabel(): string
    {
        return __('developer::navigations.groups.architecture_compliance');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('developer::navigations.groups.engineering');
    }

    public function mount(): void
    {
        if (Filament::auth()->check()
            && ($module = app(ModuleFeatureCatalogue::class)->disabledClass(static::class, 'page')) !== null) {
            throw new ModuleUnavailable($module);
        }

        app(DeveloperAccess::class)->authorize('view_architecture_compliance');
    }

    public function hydrate(): void
    {
        if (Filament::auth()->check()
            && ($module = app(ModuleFeatureCatalogue::class)->disabledClass(static::class, 'page')) !== null) {
            throw new ModuleUnavailable($module);
        }

        $this->mount();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('scan_modal')
                ->label(__('developer::actions.scan'))
                ->requiresConfirmation()
                ->databaseTransaction(false)
                ->action(function (): void {
                    $actor = app(DeveloperAccess::class)->authorize('manage_architecture_findings');
                    $request = ArchitectureScanRequest::query()
                        ->create([
                            'requested_by' => $actor->getKey(),
                            'status' => 'queued',
                            // The worker fingerprints the source, not the Livewire request.
                            'source_hash' => str_repeat('0', 64),
                            'analyzer_version' => ArchitectureAnalyzer::VERSION,
                        ]);
                    RunArchitectureScan::dispatch($request->getKey())->afterCommit();
                    Notification::make()
                        ->title(__('developer::notifications.scan.success.title'))
                        ->body(__('developer::notifications.queued_request_processing_notice', ['value_1' => $request->getKey()]))
                        ->success()
                        ->send();
                })
                ->visible(fn (): bool => app(DeveloperAccess::class)->allows('manage_architecture_findings')),
            Action::make('prune_compliance_history_modal')
                ->label(__('developer::actions.retention.prune_scans'))
                ->color('danger')
                ->databaseTransaction(false)
                ->visible(fn (): bool => app(DeveloperAccess::class)->allows('manage_developer_retention'))
                ->modalDescription(__('developer::actions.modal.scan_retention_review_description'))
                ->schema([
                    Textarea::make('reason')
                        ->label(__('developer::labels.reason'))
                        ->required()
                        ->minLength(15)
                        ->maxLength(1000),
                    TextInput::make('limit')
                        ->label(__('developer::labels.limit'))
                        ->numeric()
                        ->integer()
                        ->minValue(1)
                        ->maxValue(500)
                        ->default(100)
                        ->required(),
                ])
                ->action(function (array $data): void {
                    $result = app(ComplianceRetention::class)->execute($data['reason'], (int) $data['limit']);
                    Notification::make()
                        ->title(__('developer::notifications.old_scans_removed', ['value_1' => $result['runs']]))
                        ->success()
                        ->send();
                }),
        ];
    }

    protected function getViewData(): array
    {
        $this->mount();
        $run = ComplianceRun::query()->latest('id')->first();

        // No source hashing during page rendering or Livewire polling. Freshness
        // requires a new queued scan; age/version are only metadata checks.
        return [
            'requests' => ArchitectureScanRequest::query()
                ->latest('id')
                ->limit(10)
                ->get(),
            'report' => $run?->report,
            'ageValid' => $run !== null
                && $run->analyzer_version === ArchitectureAnalyzer::VERSION
                && $run->created_at->between(now()->subHours((int) config('developer.compliance_evidence_max_age_hours', 24)), now()),
        ];
    }
}
