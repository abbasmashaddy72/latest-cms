<?php

declare(strict_types=1);

namespace Modules\Developer\Filament\Central\Pages;

use BackedEnum;
use BezhanSalleh\FilamentShield\Traits\HasPageShield;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Modules\Developer\Services\DeveloperAccess;
use Modules\Developer\Services\PulseMonitorData;
use Modules\Tenant\Exceptions\ModuleUnavailable;
use Modules\Tenant\Services\ModuleFeatureCatalogue;

class PulseMonitor extends Page
{
    use HasPageShield {
        canAccess as private shieldCanAccess;
    }

    public string $tab = 'overview';

    public string $period = '1_hour';

    protected static ?int $navigationSort = 22;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-presentation-chart-line';

    protected string $view = 'developer::filament.pulse-monitor';

    public static function getNavigationGroup(): ?string
    {
        return __('developer::navigations.groups.engineering');
    }

    public static function canAccess(): bool
    {
        if (app(ModuleFeatureCatalogue::class)->disabledClass(static::class, 'page') !== null) {
            return false;
        }

        return Filament::auth()->check() && static::shieldCanAccess() && app(DeveloperAccess::class)->allows('view_pulse');
    }

    public function mount(): void
    {
        if (Filament::auth()->check()
            && ($module = app(ModuleFeatureCatalogue::class)->disabledClass(static::class, 'page')) !== null) {
            throw new ModuleUnavailable($module);
        }

        app(DeveloperAccess::class)->authorize('view_pulse');
    }

    public function hydrate(): void
    {
        if (Filament::auth()->check()
            && ($module = app(ModuleFeatureCatalogue::class)->disabledClass(static::class, 'page')) !== null) {
            throw new ModuleUnavailable($module);
        }

        app(DeveloperAccess::class)->authorize('view_pulse');
    }

    public function selectTab(string $tab): void
    {
        app(DeveloperAccess::class)->authorize('view_pulse');
        abort_unless(in_array($tab, ['overview', 'requests', 'queries', 'exceptions', 'jobs', 'cache', 'native'], true), 404);
        $this->tab = $tab;
    }

    public function selectPeriod(string $period): void
    {
        app(DeveloperAccess::class)->authorize('view_pulse');
        abort_unless(in_array($period, ['1_hour', '6_hours', '24_hours', '7_days'], true), 422);
        $this->period = $period;
    }

    public function getTitle(): string
    {
        return __('developer::navigations.pulse_performance_monitoring');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('refresh')
                ->label(__('developer::actions.refresh'))
                ->icon('heroicon-o-arrow-path')
                ->action(fn () => app(DeveloperAccess::class)->authorize('view_pulse')),
            Action::make('openNativeDashboard')
                ->label(__('developer::actions.open_native_pulse_dashboard'))
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->url(fn (): string => url(trim((string) config('pulse.path', 'pulse'), '/')))
                ->openUrlInNewTab(),
        ];
    }

    protected function getViewData(): array
    {
        app(DeveloperAccess::class)->authorize('view_pulse');
        $nativeDomain = config('pulse.domain');

        return [
            'snapshot' => app(PulseMonitorData::class)->snapshot($this->tab, $this->period),
            'nativeUrl' => $nativeDomain ? (request()->getScheme() . '://' . $nativeDomain . '/' . trim((string) config('pulse.path', 'pulse'), '/')) : url(trim((string) config('pulse.path', 'pulse'), '/')),
            'canEmbedNative' => ! $nativeDomain || $nativeDomain === request()->getHost(),
        ];
    }
}
