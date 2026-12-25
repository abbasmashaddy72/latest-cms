<?php

declare(strict_types=1);

namespace Modules\Developer\Filament\Central\Pages;

use BackedEnum;
use BezhanSalleh\FilamentShield\Traits\HasPageShield;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Livewire\Attributes\Locked;
use Modules\Developer\Services\DeveloperAccess;
use Modules\Developer\Services\DiagnosticConfiguration;
use Modules\Developer\Services\DiagnosticRetention;
use Modules\Developer\Services\HorizonConfiguration;
use Modules\Developer\Services\HorizonProfiles;
use Modules\Developer\Services\OperationalHealth;
use Modules\Filament\Concerns\HasNavigationTitle;
use Modules\Tenant\Exceptions\ModuleUnavailable;
use Modules\Tenant\Services\ModuleFeatureCatalogue;

class Operations extends Page
{
    use HasNavigationTitle;
    use HasPageShield {
        canAccess as private shieldCanAccess;
    }

    #[Locked]
    public ?array $profilePreview = null;

    protected static ?int $navigationSort = 16;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-cpu-chip';

    protected string $view = 'developer::filament.operations';

    public static function canAccess(): bool
    {
        if (app(ModuleFeatureCatalogue::class)->disabledClass(static::class, 'page') !== null) {
            return false;
        }

        if (! Filament::auth()->check() || ! static::shieldCanAccess()) {
            return false;
        }

        return app(DeveloperAccess::class)->allows();
    }

    public static function getNavigationLabel(): string
    {
        return __('developer::navigations.engineering_operations_heading');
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

        app(DeveloperAccess::class)->authorize();
    }

    public function hydrate(): void
    {
        if (Filament::auth()->check()
            && ($module = app(ModuleFeatureCatalogue::class)->disabledClass(static::class, 'page')) !== null) {
            throw new ModuleUnavailable($module);
        }

        app(DeveloperAccess::class)->authorize();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('temporary_diagnostics_modal')
                ->label(__('developer::actions.temporary_diagnostics'))
                ->databaseTransaction(false)
                ->visible(fn (): bool => config('developer.runtime_diagnostics_allowed', false) === true && app(DeveloperAccess::class)->allows('manage_developer_diagnostics'))
                ->schema([
                    Toggle::make('enabled')
                        ->label(__('developer::labels.enabled'))
                        ->default(false),
                    TextInput::make('module')
                        ->label(__('developer::labels.module'))
                        ->required()
                        ->maxLength(120),
                    TextInput::make('category')
                        ->label(__('developer::labels.category'))
                        ->required()
                        ->maxLength(120),
                    TextInput::make('minutes')
                        ->label(__('developer::labels.minutes'))
                        ->integer()
                        ->minValue(1)
                        ->maxValue(60)
                        ->default(15)
                        ->required(),
                    Textarea::make('reason')
                        ->label(__('developer::labels.reason'))
                        ->minLength(15)
                        ->maxLength(1000)
                        ->required(),
                ])
                ->action(function (array $data): void {
                    $result = app(DiagnosticConfiguration::class)->change((bool) $data['enabled'], $data['module'], $data['category'], (int) $data['minutes'], $data['reason']);
                    Notification::make()
                        ->title(__('developer::notifications.temporary_diagnostics.success.title'))
                        ->body(__('developer::notifications.expires_at_required_error', ['value_1' => gmdate(DATE_ATOM, $result['expires_at'])]))
                        ->success()
                        ->send();
                }),
            Action::make('preview_profile_drawer')
                ->label(__('developer::actions.preview_profile'))
                ->schema([
                    Select::make('profile')
                        ->label(__('developer::labels.profile'))
                        ->options(array_combine([...array_keys(HorizonProfiles::PROFILES), 'custom'], [...array_keys(HorizonProfiles::PROFILES), 'custom']))
                        ->default('small-shared')
                        ->required(),
                    TextInput::make('cpu')
                        ->label(__('developer::labels.cpu'))
                        ->integer()
                        ->minValue(2)
                        ->maxValue(128),
                    TextInput::make('ram')
                        ->label(__('developer::labels.ram'))
                        ->integer()
                        ->minValue(4096)
                        ->maxValue(1048576),
                    Select::make('mode')
                        ->label(__('developer::labels.mode'))
                        ->options([
                            'shared' => __('developer::labels.shared_webdatabase_host'),
                            'dedicated' => __('developer::labels.dedicated_queue_host'),
                        ]),
                    TextInput::make('reserve')
                        ->label(__('developer::labels.reserve'))
                        ->integer()
                        ->minValue(768)
                        ->maxValue(1048576),
                    TextInput::make('hosts')
                        ->label(__('developer::labels.hosts'))
                        ->integer()
                        ->default(1)
                        ->minValue(1)
                        ->maxValue(100)
                        ->required(),
                    TextInput::make('cluster_workers')
                        ->label(__('developer::labels.cluster_workers'))
                        ->integer()
                        ->default(32)
                        ->minValue(5)
                        ->maxValue(10000)
                        ->required(),
                    TextInput::make('peak_memory')
                        ->label(__('developer::labels.peak_memory'))
                        ->integer()
                        ->default(256)
                        ->minValue(128)
                        ->maxValue(4096)
                        ->helperText(__('developer::messages.peak_memory_helper_text'))
                        ->required(),
                ])
                ->action(function (array $data): void {
                    app(DeveloperAccess::class)->authorize();
                    $this->profilePreview = app(HorizonConfiguration::class)->preview($data);
                }),
            Action::make('prune_diagnostics_modal')
                ->label(__('developer::actions.retention.prune_diagnostics'))
                ->color('danger')
                ->databaseTransaction(false)
                ->visible(fn (): bool => app(DeveloperAccess::class)->allows('manage_developer_retention'))
                ->modalDescription(function (): string {
                    app(DeveloperAccess::class)->authorize('manage_developer_retention');
                    $counts = app(DiagnosticRetention::class)->preview();

                    return __('developer::actions.modal.issue_retention_eligibility_description', ['value_1' => $counts['issues'], 'value_2' => $counts['analyses']]);
                })->requiresConfirmation()
                ->schema([
                    Textarea::make('reason')
                        ->label(__('developer::labels.reason'))
                        ->minLength(15)
                        ->maxLength(1000)
                        ->required(),
                    TextInput::make('limit')
                        ->label(__('developer::labels.limit'))
                        ->integer()
                        ->minValue(1)
                        ->maxValue(2000)
                        ->default(500)
                        ->required(),
                ])
                ->action(function (array $data): void {
                    app(DeveloperAccess::class)->authorize('manage_developer_retention');
                    $result = app(DiagnosticRetention::class)->execute($data['reason'], (int) $data['limit']);
                    Notification::make()
                        ->title(__('developer::notifications.prune_diagnostics.success.title'))
                        ->body(__('developer::notifications.prune_diagnostics.success.description', [
                            'issues' => $result['issues'],
                            'analyses' => $result['analyses'],
                            'operation' => $result['operation'],
                        ]))
                        ->success()
                        ->send();
                }),
        ];
    }

    protected function getViewData(): array
    {
        return ['health' => app(OperationalHealth::class)->snapshot()];
    }
}
