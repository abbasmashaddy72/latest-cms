<?php

declare(strict_types=1);

namespace Modules\Security\Filament\Central\Pages;

use BackedEnum;
use BezhanSalleh\FilamentShield\Traits\HasPageShield;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Modules\Base\Contracts\ContextProvider;
use Modules\Filament\Concerns\HasNavigationTitle;
use Modules\Filament\Support\PanelIds;
use Modules\Security\Services\QuarantineRetention;
use Modules\Security\Services\SecurityAccess;
use Modules\Security\Services\SecurityRetention;
use Modules\Tenant\Exceptions\ModuleUnavailable;
use Modules\Tenant\Services\ModuleFeatureCatalogue;

class SecurityOperations extends Page
{
    use HasNavigationTitle;
    use HasPageShield {
        canAccess as private shieldCanAccess;
    }

    protected static ?int $navigationSort = 10;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-shield-check';

    protected string $view = 'security::filament.operations';

    public static function getNavigationLabel(): string
    {
        return __('security::navigations.security_operations_retention_heading');
    }

    public static function getNavigationGroup(): ?string
    {
        return __('security::navigations.groups.firewall');
    }

    public static function canAccess(): bool
    {
        if (Filament::getCurrentPanel()?->getId() !== PanelIds::CENTRAL) {
            return false;
        }

        if (app(ModuleFeatureCatalogue::class)->disabledClass(static::class, 'page') !== null) {
            return false;
        }

        if (! Filament::auth()->check() || ! static::shieldCanAccess()) {
            return false;
        }

        return app(SecurityAccess::class)->allows('manage_security_retention');
    }

    public function mount(): void
    {
        if (Filament::auth()->check()
            && ($module = app(ModuleFeatureCatalogue::class)->disabledClass(static::class, 'page')) !== null) {
            throw new ModuleUnavailable($module);
        }

        abort_unless(self::canAccess(), 403);
    }

    public function hydrate(): void
    {
        if (Filament::auth()->check()
            && ($module = app(ModuleFeatureCatalogue::class)->disabledClass(static::class, 'page')) !== null) {
            throw new ModuleUnavailable($module);
        }

        abort_unless(self::canAccess(), 403);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('prune_operational_events_modal')
                ->label(__('security::actions.retention.prune_events'))
                ->color('danger')
                ->databaseTransaction(false)
                ->requiresConfirmation()
                ->modalDescription(function (): string {
                    $preview = app(SecurityRetention::class)->preview(app(ContextProvider::class)->current()->tenantId);

                    return __('security::actions.modal.telemetry_retention_eligibility_description', ['value_1' => $preview['eligible']]);
                })
                ->schema([
                    Textarea::make('reason')
                        ->label(__('security::labels.reason'))
                        ->minLength(15)
                        ->maxLength(1000)
                        ->required(),
                    TextInput::make('limit')
                        ->label(__('security::labels.limit'))
                        ->integer()
                        ->minValue(1)
                        ->maxValue(2000)
                        ->default(500)
                        ->required(),
                ])
                ->action(function (array $data): void {
                    abort_unless(self::canAccess(), 403);
                    $result = app(SecurityRetention::class)->execute(app(ContextProvider::class)->current()->tenantId, $data['reason'], (int) $data['limit']);
                    Notification::make()
                        ->title(__('security::notifications.prune_operational_events.success.title'))
                        ->body(__('security::notifications.prune_operational_events.success.description', ['deleted' => $result['deleted'], 'operation' => $result['operation']]))
                        ->success()
                        ->send();
                }),
            Action::make('prune_quarantine_modal')
                ->label(__('security::actions.retention.prune_uploads'))
                ->color('danger')
                ->databaseTransaction(false)
                ->requiresConfirmation()
                ->modalDescription(function (): string {
                    $preview = app(QuarantineRetention::class)->preview();

                    return __('security::actions.quarantine_preview', ['eligible' => $preview['eligible_in_scan'], 'inspected' => $preview['inspected']]);
                })
                ->schema([
                    Textarea::make('reason')
                        ->label(__('security::labels.reason'))
                        ->minLength(15)
                        ->maxLength(1000)
                        ->required(),
                    TextInput::make('limit')
                        ->label(__('security::labels.limit'))
                        ->integer()
                        ->minValue(1)
                        ->maxValue(2000)
                        ->default(500)
                        ->required(),
                ])
                ->action(function (array $data): void {
                    abort_unless(self::canAccess(), 403);
                    $result = app(QuarantineRetention::class)->execute($data['reason'], (int) $data['limit']);
                    Notification::make()
                        ->title(__('security::notifications.prune_quarantine.info.title'))
                        ->body(__('security::notifications.prune_quarantine.info.description', [
                            'deleted' => $result['deleted'],
                            'failed' => $result['failed'],
                            'operation' => $result['operation'],
                        ]))
                        ->status($result['failed'] ? 'warning' : 'success')
                        ->send();
                }),
        ];
    }

    protected function getViewData(): array
    {
        abort_unless(self::canAccess(), 403);

        return ['retention' => app(SecurityRetention::class)->preview(app(ContextProvider::class)->current()->tenantId)];
    }
}
