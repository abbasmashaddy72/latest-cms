<?php

declare(strict_types=1);

namespace Modules\Filament\Reports;

use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Gate;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Modules\Base\Enums\QueueName;
use Modules\Base\Settings\SettingsContextResolver;
use Modules\Base\Settings\SettingsScope;
use Modules\Base\Traits\CapturesJobContext;
use Modules\Base\Traits\HasDateRangeParser;
use RuntimeException;

abstract class QueuedReport implements ShouldQueue
{
    use CapturesJobContext;
    use Dispatchable;
    use HasDateRangeParser;
    use InteractsWithQueue;
    use Queueable;

    // Reports persist scalar IDs, not Eloquent models. Native serialization
    // preserves the inherited readonly tenantId during worker restoration.
    // Avoid SerializesModels here: its reflection-based __unserialize() can
    // fail initializing the property on PHP 8.3.

    public int $timeout = 600;

    public int $tries = 2;

    /** @var class-string<Model&Authenticatable> */
    protected string $reportUserClass;

    protected int|string $reportUserId;

    protected string $reportPermission;

    protected string $reportContext;

    protected string $reportOrigin;

    protected function prepareReport(Model $user, string $permission, string|array $dateRange): void
    {
        $this->parseDateRange($dateRange);

        if (! $user instanceof Authenticatable || $user->getKey() === null) {
            throw new RuntimeException('A persisted, authenticated report recipient is required.');
        }

        // Queue payloads contain only identifiers; tenant DB connections may not
        // exist until the worker initializes tenancy, after unserialization.
        $this->tenantId = $this->captureTenantIdentifier(true);
        $this->reportUserClass = $user::class;
        $this->reportUserId = $user->getKey();
        $this->reportPermission = $permission;
        $this->reportContext = app(SettingsContextResolver::class)->resolve(SettingsScope::Both)->cacheKey('reports');
        $this->reportOrigin = request()->getSchemeAndHttpHost();
        $this->onQueue(QueueName::Reports->onDefaultConnection())->afterCommit();
    }

    /** Execute all tenant model lookups only after the captured context is restored. */
    protected function runReport(string $module, callable $operation): void
    {
        $this->runInCapturedContext($module, function () use ($operation): void {
            $this->assertReportContext();
            $user = $this->reportUser();
            abort_unless((bool) ($user->is_active ?? true), 403);

            // Bind only the captured, reloaded actor to this report execution.
            // Restore the worker's previous guard and user even on failure.
            $context = app(SettingsContextResolver::class)->resolve(SettingsScope::Both);
            $guardName = $context->scope === 'tenant' ? 'tenant' : 'web';
            $auth = auth();
            $previousDriver = $auth->getDefaultDriver();
            $guard = auth($guardName);
            $previousUser = $guard->user();
            $auth->shouldUse($guardName);
            $guard->setUser($user);

            try {
                $operation();
            } finally {
                if ($previousUser !== null) {
                    $guard->setUser($previousUser);
                } else {
                    $guard->forgetUser();
                }

                $auth->shouldUse($previousDriver);
            }
        });
    }

    protected function authorizeReport(Model $entity): void
    {
        $this->assertReportContext();
        $user = $this->reportUser();
        abort_unless((bool) ($user->is_active ?? true), 403);
        // runReport() establishes and later restores the authenticated actor.
        Gate::forUser($user)->authorize($this->reportPermission);
        Gate::forUser($user)->authorize('view', $entity);
    }

    protected function publishReport(WithMultipleSheets $export, string $title): void
    {
        $this->assertReportContext();
        $user = $this->reportUser();
        $storage = app(PrivateReportStorage::class);
        $report = $storage->store($export, $user, $this->reportPermission, $title);
        Notification::make()
            ->title(__('filament-infrastructure::notifications.report_ready_label'))
            ->body($title)
            ->success()
            ->actions([
                Action::make('download')
                    ->label(__('filament-infrastructure::actions.reports.download'))
                    ->url($storage->url($report, $this->reportOrigin))
                    ->openUrlInNewTab(),
            ])
            ->sendToDatabase($user);
    }

    private function assertReportContext(): void
    {
        $context = app(SettingsContextResolver::class)->resolve(SettingsScope::Both);

        if ($context->cacheKey('reports') !== $this->reportContext) {
            throw new RuntimeException('The queued report was initialized in a different database context.');
        }
    }

    private function reportUser(): Model|Authenticatable
    {
        $user = $this->reportUserClass::query()->findOrFail($this->reportUserId);

        if (! $user instanceof Authenticatable) {
            throw new RuntimeException('The report recipient is not authenticatable.');
        }

        return $user;
    }
}
