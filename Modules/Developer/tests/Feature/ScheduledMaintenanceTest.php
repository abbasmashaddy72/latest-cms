<?php

declare(strict_types=1);

namespace Modules\Developer\Tests\Feature;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Laravel\Horizon\Events\MasterSupervisorLooped;
use Laravel\Horizon\Events\MasterSupervisorOutOfMemory;
use Laravel\Horizon\Listeners\MonitorMasterSupervisorMemory;
use Laravel\Horizon\MasterSupervisor;
use Livewire\Livewire;
use Modules\Acct\Jobs\ClosePettyCashAccountDaily;
use Modules\API\Models\UsageLog;
use Modules\Base\Modules\ModuleRegistry;
use Modules\Developer\Filament\Central\Pages\ScheduleMonitor;
use Modules\Developer\Models\ScheduleExecution;
use Modules\Developer\Services\ScheduleCatalog;
use Modules\Developer\Services\ScheduleExecutionRecorder;
use Modules\Filament\Models\GeneratedReport;
use Modules\InCore\Jobs\UpdatePolicyStatusJob;
use Modules\Tenant\Jobs\RunScheduledMaintenance;
use Modules\Tenant\Models\Tenant;
use RuntimeException;
use Spatie\Activitylog\Models\Activity;
use Tests\Support\FilamentRuntimeTestCase;

class ScheduledMaintenanceTest extends FilamentRuntimeTestCase
{
    public static function scheduledProbe(): int
    {
        return 1;
    }

    public function test_horizon_master_tolerates_modular_boot_memory_but_still_recycles_above_its_limit(): void
    {
        $limit = config('horizon.memory_limit');
        self::assertIsInt($limit);
        self::assertGreaterThan(139, $limit);

        $master = $this->getMockBuilder(MasterSupervisor::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['memoryUsage', 'terminate', 'output'])
            ->getMock();
        $master->method('memoryUsage')->willReturn(139, $limit + 1, $limit + 1);
        $master->expects(self::once())->method('terminate')->with(12);
        $master->expects(self::once())->method('output');
        Event::fake([MasterSupervisorOutOfMemory::class]);
        $listener = new MonitorMasterSupervisorMemory;
        $event = new MasterSupervisorLooped($master);

        $listener->handle($event);
        Event::assertNotDispatched(MasterSupervisorOutOfMemory::class);
        $listener->handle($event);

        Event::assertDispatched(MasterSupervisorOutOfMemory::class);
    }

    public function test_module_ownership_uses_registered_classes_and_identifies_jobs_callbacks_and_framework_commands(): void
    {
        $this->enterPanel('central');
        $schedule = app(Schedule::class);
        $registeredApi = collect($schedule->events())
            ->filter(fn ($event): bool => ScheduleCatalog::metadata($event)['signature'] === 'api:prune')
            ->values();
        self::assertCount(1, $registeredApi);
        self::assertSame('0 0 * * *', $registeredApi[0]->expression);
        self::assertTrue($registeredApi[0]->withoutOverlapping);
        self::assertTrue($registeredApi[0]->onOneServer);
        self::assertSame('job', ScheduleCatalog::metadata($registeredApi[0])['kind']);
        $command = $schedule->command('data-management:backups')->everyMinute();
        self::assertSame('Tenant', ScheduleCatalog::metadata($command)['module']);
        self::assertSame('command', ScheduleCatalog::metadata($command)['kind']);
        $job = $schedule->job(new RunScheduledMaintenance('api:prune'))->daily();
        self::assertSame('API', ScheduleCatalog::metadata($job)['module']);
        self::assertSame('job', ScheduleCatalog::metadata($job)['kind']);
        self::assertSame('api:prune', ScheduleCatalog::metadata($job)['signature']);
        $callback = $schedule->call(fn (): int => 1);
        self::assertSame('callback', ScheduleCatalog::metadata($callback)['kind']);
        self::assertSame('Developer', ScheduleCatalog::metadata($callback)['module']);
        self::assertSame('Developer', ScheduleCatalog::metadata($schedule->call(self::class . '::scheduledProbe'))['module']);
        self::assertSame('Developer', ScheduleCatalog::metadata($schedule->call([self::class, 'scheduledProbe']))['module']);
        self::assertSame('Framework', ScheduleCatalog::metadata($schedule->command('cache:clear'))['module']);
        foreach (RunScheduledMaintenance::WORKLOADS as $name => [$owner, $tenantWork]) {
            $registered = Artisan::all()[$name];
            self::assertNotNull($registered);
            self::assertSame(str_starts_with($registered::class, 'Modules\\') ? app(ModuleRegistry::class)->get($owner)->moduleName : 'Framework', ScheduleCatalog::metadata($registered::class)['module']);
            if ($tenantWork) {
                self::assertTrue($registered->getDefinition()->hasOption('tenants'), $name);
            }
        }
    }

    public function test_tenant_panel_cannot_mount_the_central_schedule_monitor(): void
    {
        $this->enterPanel('insure360', ['motor']);
        Livewire::test(ScheduleMonitor::class)->assertForbidden();
    }

    public function test_midnight_api_retention_dispatches_and_prunes_only_expired_rows(): void
    {
        $this->enterPanel('central');
        config(['api.usage_retention_days' => 30]);
        $midnight = now('UTC')->setDate(2026, 4, 1)->startOfDay();
        $this->travelTo($midnight->copy()->subMinute());
        $event = collect(app(Schedule::class)->events())->sole(fn ($event): bool => ScheduleCatalog::metadata($event)['signature'] === 'api:prune');
        $cutoff = $midnight->copy()->subDays(30);
        $usage = [
            'endpoint_id' => 'retention-fixture',
            'method' => 'GET',
            'status' => 200,
            'duration_ms' => 1,
        ];
        UsageLog::query()
            ->create([
                ...$usage,
                'request_id' => 'expired',
                'created_at' => $cutoff->copy()->subSecond(),
            ]);
        UsageLog::query()
            ->create([
                ...$usage,
                'request_id' => 'boundary',
                'created_at' => $cutoff,
            ]);
        UsageLog::query()
            ->create([
                ...$usage,
                'request_id' => 'recent',
                'created_at' => $midnight,
            ]);

        self::assertFalse($event->isDue($this->app));
        $this->travelTo($midnight);
        self::assertTrue($event->isDue($this->app));
        self::assertTrue($event->filtersPass($this->app));
        $event->run($this->app);
        self::assertSame(3, UsageLog::query()->count());
        $job = Bus::dispatched(RunScheduledMaintenance::class)->sole();
        self::assertSame('redis_long', $job->connection);
        self::assertSame('long', $job->queue);
        self::assertNull($job->tenantId);

        $job->handle();
        $job->handle();

        self::assertSame(['boundary', 'recent'], UsageLog::query()
            ->orderBy('request_id')
            ->pluck('request_id')
            ->all());
        self::assertFalse(tenancy()->initialized);
    }

    public function test_heartbeat_command_refreshes_the_central_receipt_and_expires_without_another_tick(): void
    {
        $this->enterPanel('insure360', ['motor']);
        $this->freezeSecond();
        $tenantId = tenant('id');
        $key = 'developer:scheduler:heartbeat';
        config(['custom.version' => 'heartbeat-fixture']);
        $this->artisan('developer:scheduler-heartbeat')->assertSuccessful();
        self::assertSame($tenantId, tenant('id'));
        $this->travel(4)->minutes();
        $this->artisan('developer:scheduler-heartbeat')->assertSuccessful();
        self::assertSame($tenantId, tenant('id'));
        tenancy()->end();

        self::assertSame(['at' => now()->toIso8601String(), 'release' => 'heartbeat-fixture'], Cache::get($key));
        $this->travel(6)->minutes();
        self::assertNull(Cache::get($key));
    }

    public function test_monitor_history_paginates_filters_and_sorts_without_the_old_hundred_row_limit(): void
    {
        $this->enterPanel('central');
        foreach (range(1, 125) as $number) {
            ScheduleExecution::create([
                'id' => (string) Str::uuid(),
                'task_key' => hash('sha256', (string) $number),
                'description' => 'Recorded command ' . $number,
                'module' => $number % 2 ? 'Tenant' : 'Developer',
                'status' => 'completed',
                'trigger' => 'scheduled',
                'started_at' => now()->subSeconds($number),
            ]);
        }
        $page = Livewire::test(ScheduleMonitor::class)
            ->assertOk()
            ->call('selectTab', 'history')
            ->set('tableFilters', null)
            ->assertSuccessful()
            ->set('tableDeferredFilters', null)
            ->assertSuccessful();
        self::assertSame(125, $page->instance()->getTableRecords()->total());
        self::assertSame(25, $page->instance()->getTableRecords()->perPage());
        $page->set('tableRecordsPerPage', 'all')->assertSuccessful();
        self::assertSame(25, $page->instance()->getTableRecords()->perPage());
        $page->set('tableRecordsPerPage', 1000000)->assertSuccessful();
        self::assertSame(25, $page->instance()->getTableRecords()->perPage());
        $page->filterTable('module', 'Tenant')->sortTable('started_at', 'asc')->assertSuccessful();
        self::assertSame(63, $page->instance()->getTableRecords()->total());
        $page->searchTable('Recorded command 125');
        self::assertSame(1, $page->instance()->getTableRecords()->total());
    }

    public function test_tenant_housekeeping_runs_only_for_the_selected_tenant_and_preserves_inactive_tenants(): void
    {
        $first = $this->phaseTenant('queued-housekeeping-one', ['motor']);
        $second = $this->phaseTenant('queued-housekeeping-two', ['motor']);
        $first->update(['is_active' => false]);
        $createExpiredCache = function (): void {
            app('db')->connection('tenant')->table('cache')->insert([
                'key' => 'expired-scheduled-fixture',
                'value' => 'old',
                'expiration' => now()->subMinute()->timestamp,
            ]);
        };
        $first->run($createExpiredCache);
        $second->run($createExpiredCache);
        (new RunScheduledMaintenance('app:cleanup', (string) $first->id))->handle();
        self::assertFalse(tenancy()->initialized);
        self::assertFalse($first->run(fn (): bool => app('db')->connection('tenant')->table('cache')->where('key', 'expired-scheduled-fixture')->exists()));
        self::assertTrue($second->run(fn (): bool => app('db')->connection('tenant')->table('cache')->where('key', 'expired-scheduled-fixture')->exists()));
        self::assertTrue(ScheduleExecution::query()->where('description', 'app:cleanup')->where('tenant_id', $first->id)->where('trigger', 'queued')->where('status', 'completed')->exists());
        Artisan::spy();
        (new RunScheduledMaintenance('policy:update-renewed-at', (string) $first->id))->handle();
        Artisan::shouldNotHaveReceived('call');
        self::assertFalse(tenancy()->initialized);
    }

    public function test_dispatch_is_bounded_unique_and_central_jobs_preserve_actual_handler_history(): void
    {
        $this->enterPanel('central');
        Queue::fake();
        foreach (range(1, 51) as $number) {
            Tenant::create([...$this->identity('bounded-' . $number), 'provisioning_status' => 'ready']);
        }
        $dispatch = new RunScheduledMaintenance('app:cleanup');
        self::assertSame('redis_long', $dispatch->connection);
        self::assertSame('long', $dispatch->queue);
        self::assertLessThan(config('horizon.defaults.supervisor-long.timeout'), $dispatch->timeout);
        self::assertLessThan(config('queue.connections.redis_long.retry_after'), config('horizon.defaults.supervisor-long.timeout'));
        self::assertSame([60, 300, 900], $dispatch->backoff());
        self::assertContains('tenant:central', $dispatch->tags());
        $dispatch->handle();
        Bus::assertDispatched(RunScheduledMaintenance::class, 51);
        $dispatch->handle();
        Bus::assertDispatched(RunScheduledMaintenance::class, 51);
        Bus::assertDispatched(RunScheduledMaintenance::class, fn ($job): bool => $job->afterTenant !== null && $job->tenantId === null);
        self::assertNotSame((new RunScheduledMaintenance('app:cleanup', 'one'))->uniqueId(), (new RunScheduledMaintenance('app:cleanup', 'two'))->uniqueId());
        self::assertNotSame($dispatch->uniqueId(), (new RunScheduledMaintenance('app:cleanup', 'page:first'))->uniqueId());
        self::assertFalse(tenancy()->initialized);
        Storage::fake('local');
        $disk = Storage::disk('local');
        $disk->put('reports/expired-fixture.csv', 'expired');
        $report = GeneratedReport::create([
            'user_type' => auth('web')->user()::class,
            'user_id' => (string) auth('web')->id(),
            'scope' => 'central',
            'permission' => 'view_horizon',
            'title' => 'Expired fixture',
            'disk' => 'local',
            'path' => 'reports/expired-fixture.csv',
            'filename' => 'expired.csv',
            'expires_at' => now()->subDay(),
        ]);
        (new RunScheduledMaintenance('reports:prune'))->handle();
        self::assertFalse(GeneratedReport::query()->whereKey($report->id)->exists());
        $disk->assertMissing('reports/expired-fixture.csv');
        self::assertTrue(ScheduleExecution::query()->where('description', 'reports:prune')->where('trigger', 'queued')->where('status', 'completed')->exists());
    }

    public function test_policy_and_petty_cash_sweeps_dispatch_only_the_selected_tenant(): void
    {
        $this->enterPanel('central');
        $tenant = $this->phaseTenant('bounded-business-maintenance', ['motor', 'acct']);
        (new RunScheduledMaintenance('policy:update-status', (string) $tenant->id))->handle();
        (new RunScheduledMaintenance('run:close-petty-cash-account-daily-for-all-tenants', (string) $tenant->id))->handle();
        Bus::assertDispatchedTimes(UpdatePolicyStatusJob::class, 1);
        Bus::assertDispatched(UpdatePolicyStatusJob::class, fn ($job): bool => $job->tenantId === (string) $tenant->id);
        Bus::assertDispatchedTimes(ClosePettyCashAccountDaily::class, 1);
        Bus::assertDispatched(ClosePettyCashAccountDaily::class, fn ($job): bool => $job->tenantId === (string) $tenant->id);
        self::assertFalse(tenancy()->initialized);
        foreach ([
            'policy:update-status',
            'run:close-petty-cash-account-daily-for-all-tenants',
            'activitylog:cleanup',
            'activitylog:clean',
            'firewall:clean',
        ] as $signature) {
            $events = collect(app(Schedule::class)->events())->filter(fn ($event): bool => ScheduleCatalog::metadata($event)['signature'] === $signature);
            self::assertCount(1, $events);
            self::assertSame('job', ScheduleCatalog::metadata($events->first())['kind']);
            self::assertSame('0 0 * * *', $events->first()->expression);
            self::assertTrue($events->first()->withoutOverlapping);
            self::assertTrue($events->first()->onOneServer);
        }
    }

    public function test_queued_activity_retention_preserves_recent_mandatory_and_other_tenant_records(): void
    {
        $this->enterPanel('central');
        $first = $this->phaseTenant('activity-retention-first', ['motor']);
        $second = $this->phaseTenant('activity-retention-second', ['motor']);
        $seed = function (): array {
            $ids = [];
            foreach (['expired', 'recent', 'mandatory'] as $kind) {
                $record = Activity::create([
                    'log_name' => 'scheduled-retention',
                    'description' => $kind,
                    'event' => 'created',
                    'created_at' => $kind === 'recent' ? now()->subDays(10) : now()->subDays(40),
                    'idempotency_key' => $kind === 'mandatory' ? 'mandatory-retention-fixture' : null,
                ]);
                $ids[$kind] = $record->id;
            }

            return $ids;
        };
        $ids = $first->run($seed);
        $otherIds = $second->run($seed);
        $first->update(['is_active' => false]);
        (new RunScheduledMaintenance('activitylog:cleanup', (string) $first->id))->handle();
        self::assertFalse(tenancy()->initialized);
        $first->run(function () use ($ids): void {
            self::assertFalse(Activity::whereKey($ids['expired'])->exists());
            self::assertTrue(Activity::whereKey($ids['recent'])->exists());
            self::assertTrue(Activity::whereKey($ids['mandatory'])->exists());
        });
        self::assertSame(3, $second->run(fn (): int => Activity::whereKey(array_values($otherIds))->count()));
    }

    public function test_unknown_tenants_and_arbitrary_commands_are_refused_before_domain_execution(): void
    {
        $this->enterPanel('central');

        try {
            new RunScheduledMaintenance('migrate:fresh');
            self::fail('Arbitrary scheduled commands must not be accepted.');
        } catch (InvalidArgumentException) {
            self::assertTrue(true);
        }
        $this->expectException(ModelNotFoundException::class);

        try {
            (new RunScheduledMaintenance('app:cleanup', 'nonexistent-tenant'))->handle();
        } finally {
            self::assertFalse(tenancy()->initialized);
            self::assertSame(0, ScheduleExecution::query()->where('trigger', 'queued')->count());
        }
    }

    public function test_unsuccessful_command_exit_is_recorded_as_failure_and_restores_central_context(): void
    {
        $this->enterPanel('central');
        Artisan::partialMock()
            ->shouldReceive('call')
            ->once()
            ->with('reports:prune', [])
            ->andReturn(17);

        try {
            (new RunScheduledMaintenance('reports:prune'))->handle();
            self::fail('A failed command must not be recorded as successful.');
        } catch (RuntimeException) {
            self::assertFalse(tenancy()->initialized);
            self::assertTrue(ScheduleExecution::query()->where('description', 'reports:prune')->where('trigger', 'queued')->where('status', 'failed')->where('exit_code', 17)->exists());
        }
    }

    public function test_real_scheduler_events_and_failures_preserve_history_without_recording_exception_secrets(): void
    {
        $this->enterPanel('central');
        $event = app(Schedule::class)->command('data-management:backups')->everyMinute()->withoutOverlapping()->onOneServer();
        $recorder = app(ScheduleExecutionRecorder::class);
        $recorder->starting($event);
        $recorder->failed($event, new RuntimeException('sensitive-provider-secret'));
        $record = ScheduleExecution::query()->where('task_key', ScheduleCatalog::key($event))->firstOrFail();
        self::assertSame('Tenant', $record->module);
        self::assertSame('failed', $record->status);
        self::assertSame(RuntimeException::class, $record->failure_type);
        self::assertStringNotContainsString('sensitive-provider-secret', $record->toJson());
        self::assertTrue($event->withoutOverlapping);
        self::assertTrue($event->onOneServer);
        $recorder->starting($event);
        $event->exitCode = 2;
        $recorder->finished($event, 0.05);
        self::assertTrue(ScheduleExecution::query()->where('task_key', ScheduleCatalog::key($event))->where('exit_code', 2)->where('status', 'failed')->exists());
    }

    public function test_activitylog_clean_scheduled_maintenance_runs_with_force_in_production(): void
    {
        $this->enterPanel('central');
        $originalEnv = app()['env'];

        try {
            app()['env'] = 'production';
            (new RunScheduledMaintenance('activitylog:clean'))->handle();

            self::assertTrue(ScheduleExecution::query()->where('description', 'activitylog:clean')->where('trigger', 'queued')->where('status', 'completed')->exists());
        } finally {
            app()['env'] = $originalEnv;
        }
    }
}
