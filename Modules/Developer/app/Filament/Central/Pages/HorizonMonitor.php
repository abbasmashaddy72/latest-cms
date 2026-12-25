<?php

declare(strict_types=1);

namespace Modules\Developer\Filament\Central\Pages;

use BackedEnum;
use BezhanSalleh\FilamentShield\Traits\HasPageShield;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Cache;
use Laravel\Horizon\Contracts\JobRepository;
use Laravel\Horizon\Jobs\RetryFailedJob;
use Modules\Base\Diagnostics\ModuleLog;
use Modules\Developer\Services\DeveloperAccess;
use Modules\Developer\Services\HorizonMonitorData;
use Modules\Tenant\Exceptions\ModuleUnavailable;
use Modules\Tenant\Services\ModuleFeatureCatalogue;
use Throwable;

class HorizonMonitor extends Page
{
    use HasPageShield {
        canAccess as private shieldCanAccess;
    }

    public string $tab = 'overview';

    protected static ?int $navigationSort = 13;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-server-stack';

    protected string $view = 'developer::filament.horizon-monitor';

    public static function getNavigationGroup(): ?string
    {
        return __('developer::navigations.groups.engineering');
    }

    public static function canAccess(): bool
    {
        if (app(ModuleFeatureCatalogue::class)->disabledClass(static::class, 'page') !== null) {
            return false;
        }

        return Filament::auth()->check() && static::shieldCanAccess() && app(DeveloperAccess::class)->allows('view_horizon');
    }

    public function mount(): void
    {
        if (Filament::auth()->check()
            && ($module = app(ModuleFeatureCatalogue::class)->disabledClass(static::class, 'page')) !== null) {
            throw new ModuleUnavailable($module);
        }

        app(DeveloperAccess::class)->authorize('view_horizon');
    }

    public function hydrate(): void
    {
        if (Filament::auth()->check()
            && ($module = app(ModuleFeatureCatalogue::class)->disabledClass(static::class, 'page')) !== null) {
            throw new ModuleUnavailable($module);
        }

        app(DeveloperAccess::class)->authorize('view_horizon');
    }

    public function selectTab(string $tab): void
    {
        app(DeveloperAccess::class)->authorize('view_horizon');
        abort_unless(in_array($tab, ['overview', 'workload', 'supervisors', 'jobs', 'failed', 'metrics'], true), 404);
        $this->tab = $tab;
    }

    /** Explicitly privileged; viewing Horizon never grants permission to replay jobs. */
    public function retryFailedJob(string $id): void
    {
        app(DeveloperAccess::class)->authorize('manage_horizon');
        abort_unless(preg_match('/\A[a-zA-Z0-9:_-]{1,128}\z/', $id) === 1, 422);
        $job = app(JobRepository::class)->findFailed($id);
        abort_unless($job !== null, 404);

        $lock = Cache::lock('developer:horizon:retry:' . hash('sha256', $id), 60);

        if (! $lock->get()) {
            Notification::make()
                ->title(__('developer::notifications.retry_failed_job.warning.title'))
                ->warning()
                ->send();

            return;
        }

        try {
            dispatch(new RetryFailedJob($id));
            Notification::make()
                ->title(__('developer::notifications.retry_failed_job.success.title'))
                ->success()
                ->send();
        } catch (Throwable $exception) {
            $lock->release();
            ModuleLog::exception('developer', 'monitoring', 'retry_failed_job_failed', $exception);
            Notification::make()
                ->title(__('developer::notifications.retry_failed_job.error.title'))
                ->danger()
                ->send();
        }
    }

    public function getTitle(): string
    {
        return __('developer::navigations.horizon_queue_monitoring');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('refresh')
                ->label(__('developer::actions.refresh'))
                ->icon('heroicon-o-arrow-path')
                ->action(fn () => app(DeveloperAccess::class)->authorize('view_horizon')),
            Action::make('openNativeDashboard')
                ->label(__('developer::actions.open_native_dashboard'))
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->url(fn (): string => url(trim((string) config('horizon.path', 'horizon'), '/')))
                ->openUrlInNewTab(),
        ];
    }

    protected function getViewData(): array
    {
        app(DeveloperAccess::class)->authorize('view_horizon');

        return [
            'snapshot' => app(HorizonMonitorData::class)->snapshot($this->tab),
            'canManageHorizon' => app(DeveloperAccess::class)->allows('manage_horizon'),
        ];
    }
}
