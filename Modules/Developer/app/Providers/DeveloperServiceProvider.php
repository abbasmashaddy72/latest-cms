<?php

declare(strict_types=1);

namespace Modules\Developer\Providers;

use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Laravel\Horizon\Events\LongWaitDetected;
use Livewire\Livewire;
use Modules\Base\Contracts\DiagnosticSink;
use Modules\Base\Contracts\TenantIdentifier;
use Modules\Base\Diagnostics\DiagnosticPolicy;
use Modules\Base\Diagnostics\Diagnostics;
use Modules\Base\DTOs\ExecutionContext;
use Modules\Base\Events\ScheduledMaintenanceExecution;
use Modules\Base\Modules\DocumentationDefinition;
use Modules\Base\Modules\ModuleRegistry;
use Modules\Base\Modules\ModuleServiceProvider;
use Modules\Developer\Console\ArchitectureCheck;
use Modules\Developer\Console\BrowserAuthenticate;
use Modules\Developer\Console\BrowserFixtures;
use Modules\Developer\Console\BrowserInventory;
use Modules\Developer\Console\ClearInfrastructureCache;
use Modules\Developer\Console\Commands\CheckAndManageLabels;
use Modules\Developer\Console\DeploymentCheck;
use Modules\Developer\Console\ExportModuleInventory;
use Modules\Developer\Console\HorizonProfile;
use Modules\Developer\Console\ModuleStatus;
use Modules\Developer\Console\NativeAcceptance;
use Modules\Developer\Console\PruneDiagnostics;
use Modules\Developer\Console\RecordDeployment;
use Modules\Developer\Console\RetryIssueWork;
use Modules\Developer\Console\SchedulerHeartbeat;
use Modules\Developer\Console\Tooling\AddStrictTypes;
use Modules\Developer\Console\Tooling\BuildDocumentation;
use Modules\Developer\Console\Tooling\CheckAndTranslateLanguageFiles;
use Modules\Developer\Console\Tooling\CheckFoundation;
use Modules\Developer\Console\Tooling\FixMissingPhpTagsInLangFiles;
use Modules\Developer\Console\Tooling\FormatSource;
use Modules\Developer\Console\Tooling\GenerateAndAddRelationReturnTypes;
use Modules\Developer\Console\Tooling\GenerateAndModifyModels;
use Modules\Developer\Console\Tooling\GenerateModule;
use Modules\Developer\Console\Tooling\ListClasses;
use Modules\Developer\Console\Tooling\ListModels;
use Modules\Developer\Console\Tooling\Parts\AddRelationReturnTypesFromJson;
use Modules\Developer\Console\Tooling\Parts\GenerateModelRelationsJson;
use Modules\Developer\Console\Tooling\Parts\GenerateModelStructureJson;
use Modules\Developer\Console\Tooling\Parts\GenerateModifiedModelFromJson;
use Modules\Developer\Console\Tooling\RefactorEnumCases;
use Modules\Developer\Console\Tooling\ReplaceLangFiles;
use Modules\Developer\Console\Tooling\SyncPermissionDefinitions;
use Modules\Developer\Console\Tooling\UpdateAuthServiceProvider;
use Modules\Developer\Developer\DocumentationPublisher;
use Modules\Developer\Diagnostics\DeveloperDiagnosticSink;
use Modules\Developer\Diagnostics\IncidentRecorder;
use Modules\Developer\Diagnostics\RequestMetrics;
use Modules\Developer\Livewire\SecurityExplanation;
use Modules\Developer\Models\ComplianceFinding;
use Modules\Developer\Models\Issue;
use Modules\Developer\Policies\ComplianceFindingPolicy;
use Modules\Developer\Policies\IssuePolicy;
use Modules\Developer\Services\DiagnosticConfiguration;
use Modules\Developer\Services\ScheduleExecutionRecorder;
use Throwable;

class DeveloperServiceProvider extends ModuleServiceProvider
{
    protected string $moduleKey = 'developer';

    protected function registerModule(): void
    {
        $this->app->bind(DocumentationPublisher::class, fn (): DocumentationPublisher => new DocumentationPublisher(
            $this->app->make(ModuleRegistry::class),
            $this->app->make(Filesystem::class),
            base_path(),
            array_map(fn (array $page): DocumentationDefinition => new DocumentationDefinition(...$page), config('foundation.documentation.pages', [])),
        ));
        $this->app->scoped(DiagnosticConfiguration::class);
        $this->app->singleton(IncidentRecorder::class);
        $this->app->singleton(ScheduleExecutionRecorder::class);
        $this->app->bind(DiagnosticSink::class, DeveloperDiagnosticSink::class);
        $this->app->bind(DiagnosticPolicy::class, fn (): DiagnosticPolicy => new DiagnosticPolicy(fn (): array => app(DiagnosticConfiguration::class)->effective()));
    }

    protected function bootModule(): void
    {
        Event::listen(MessageLogged::class, function ($event): void {
            if (in_array($event->level, ['warning', 'error', 'critical', 'alert', 'emergency'], true)
                && $event->message !== 'Module diagnostic' && ($event->context['feature'] ?? null) !== 'issue_pipeline') {
                app(IncidentRecorder::class)->message($event->level, (string) $event->message, $event->context);
            }
        });
        Gate::policy(Issue::class, IssuePolicy::class);
        Gate::policy(ComplianceFinding::class, ComplianceFindingPolicy::class);
        DB::listen(function (QueryExecuted $query): void {
            if (! Diagnostics::muted() && app()->bound('request')) {
                $metrics = request()->attributes->get(RequestMetrics::class);

                if ($metrics instanceof RequestMetrics) {
                    try {
                        $metrics->observe($query->sql, (float) $query->time, $query->connectionName, $query->bindings, app(TenantIdentifier::class)->id());
                    } catch (Throwable) {
                        $metrics->truncated = true;
                        request()->attributes->remove(RequestMetrics::class);
                    }
                }
            }
        });
        Event::listen(JobFailed::class, function ($event): void {
            $tenantId = $event->job->payload()['tenant_id'] ?? null;
            $context = new ExecutionContext(tenantId: $tenantId === null ? null : (string) $tenantId, jobId: (string) ($event->job->uuid() ?? $event->job->getJobId() ?? 'unknown'), correlationId: Context::get('correlation_id'), release: (string) config('custom.version', 'unknown'));
            app(IncidentRecorder::class)->exception($event->exception, 'job', $context);
        });
        Event::listen(ScheduledMaintenanceExecution::class, fn ($event) => app(ScheduleExecutionRecorder::class)->queued($event));
        Event::listen(ScheduledTaskStarting::class, fn (ScheduledTaskStarting $event) => app(ScheduleExecutionRecorder::class)->starting($event->task));
        Event::listen(ScheduledTaskFinished::class, fn (ScheduledTaskFinished $event) => app(ScheduleExecutionRecorder::class)->finished($event->task, $event->runtime));
        Event::listen(ScheduledTaskFailed::class, function (ScheduledTaskFailed $event): void {
            app(ScheduleExecutionRecorder::class)->failed($event->task, $event->exception);
            app(IncidentRecorder::class)->exception($event->exception, 'schedule');
        });
        Event::listen(LongWaitDetected::class, fn ($event) => app(IncidentRecorder::class)->record('warning', [
            'module' => 'developer',
            'category' => 'queue',
            'operation' => 'queue_wait_threshold',
            'details' => [
                'queue' => $event->queue,
                'connection' => $event->connection,
                'wait_seconds' => $event->seconds,
            ],
        ]));
        Livewire::component('developer.security-explanation', SecurityExplanation::class);
        $this->commands([
            BrowserInventory::class,
            BrowserAuthenticate::class,
            BrowserFixtures::class,
            RetryIssueWork::class,
            CheckAndTranslateLanguageFiles::class,
            FormatSource::class,
            SyncPermissionDefinitions::class,
            ListClasses::class,
            AddStrictTypes::class,
            ListModels::class,
            FixMissingPhpTagsInLangFiles::class,
            UpdateAuthServiceProvider::class,
            ReplaceLangFiles::class,
            GenerateAndAddRelationReturnTypes::class,
            RefactorEnumCases::class,
            GenerateAndModifyModels::class,
            GenerateModifiedModelFromJson::class,
            GenerateModelStructureJson::class,
            AddRelationReturnTypesFromJson::class,
            GenerateModelRelationsJson::class,
            BuildDocumentation::class,
            CheckFoundation::class,
            GenerateModule::class,
            ModuleStatus::class,
            CheckAndManageLabels::class,
            ArchitectureCheck::class,
            ClearInfrastructureCache::class,
            NativeAcceptance::class,
            DeploymentCheck::class,
            HorizonProfile::class,
            PruneDiagnostics::class,
            ExportModuleInventory::class,
            SchedulerHeartbeat::class,
            RecordDeployment::class,
        ]);
    }
}
