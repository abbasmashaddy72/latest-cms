<?php

declare(strict_types=1);

namespace Modules\Base\Providers\Internal;

use Illuminate\Auth\Access\Events\GateEvaluated;
use Illuminate\Auth\Access\Response;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\Client\Events\ConnectionFailed;
use Illuminate\Http\Client\Events\RequestSending;
use Illuminate\Http\Client\Events\ResponseReceived;
use Illuminate\Mail\SendQueuedMailable;
use Illuminate\Notifications\Events\NotificationFailed;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Events\JobQueued;
use Illuminate\Queue\Events\Looping;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Modules\Base\Contracts\DiagnosticRecorder;
use Modules\Base\Diagnostics\DiagnosticPolicy;
use Modules\Base\Diagnostics\Diagnostics;
use Modules\Base\Diagnostics\LazyDiagnostics;
use Modules\Base\Diagnostics\LifecycleDiagnostics;
use Modules\Base\DTOs\ExecutionContext;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/** Framework adapters use the emitting class's owner, never a module catalogue. */
final class DiagnosticsServiceProvider extends ServiceProvider
{
    private array $jobs = [];

    private array $commands = [];

    private array $tasks = [];

    private array $requests = [];

    private ?OutputInterface $output = null;

    public function register(): void
    {
        $this->app->scoped(LifecycleDiagnostics::class);
    }

    public function boot(): void
    {
        Event::listen(RequestHandled::class, function ($event): void {
            $id = $event->request->attributes->get('request_id');

            if (is_string($id)) {
                $event->response->headers->set('X-Request-ID', $id);
            }
        });
        Event::listen(RouteMatched::class, function ($event): void {
            $module = Diagnostics::moduleFor((string) $event->route->getActionName());
            $category = $event->request->is('api/*') ? 'api' : 'requests';
            $event->request->attributes->set('diagnostics_module', $module);
            $event->request->attributes->set('diagnostics_category', $category);

            if (app(DiagnosticPolicy::class)->enabled($module, $category, 'started')
                || app(DiagnosticPolicy::class)->enabled($module, $category, 'completed')
                || app(DiagnosticPolicy::class)->enabled($module, $category, 'failed')) {
                $event->request->attributes->set('diagnostics_start', hrtime(true));
                Diagnostics::record($module, $category, 'http.started', fn (): array => [
                    'route' => $event->route->getName() ?? 'unnamed',
                    'method' => $event->request->method(),
                    'result' => 'started',
                ]);
            }
        });
        Event::listen('eloquent.*', fn (string $name, array $data) => app(LifecycleDiagnostics::class)->model($name, $data));
        Event::listen('Modules\\*', function (string $name): void {
            Diagnostics::record(Diagnostics::moduleFor($name), 'events', 'event.dispatched', fn (): array => ['class' => $name, 'result' => 'dispatched']);
        });
        Event::listen(QueryExecuted::class, fn (QueryExecuted $query) => app(LifecycleDiagnostics::class)->query($query));
        Event::listen(GateEvaluated::class, function (GateEvaluated $event): void {
            $module = Diagnostics::currentModule();

            foreach ($event->arguments as $argument) {
                $class = is_object($argument) ? $argument::class : (is_string($argument) ? $argument : '');

                if (str_starts_with($class, 'Modules\\')) {
                    $module = Diagnostics::moduleFor($class);

                    break;
                }
            }
            $allowed = $event->result instanceof Response ? $event->result->allowed() : $event->result === true;
            Diagnostics::record($module, 'policies', 'policy.evaluated', fn (): array => [
                'ability' => $event->ability,
                'allowed' => $allowed,
                'result' => $allowed ? 'allowed' : 'denied',
            ]);
        });

        foreach ([
            NotificationSending::class => 'sending',
            NotificationSent::class => 'sent',
            NotificationFailed::class => 'failed',
        ] as $class => $eventName) {
            Event::listen($class, function ($event) use ($eventName): void {
                Diagnostics::record(
                    Diagnostics::moduleFor($event->notification::class),
                    'notifications',
                    'notifications.' . $eventName,
                    fn (): array => [
                        'class' => $event->notification::class,
                        'provider' => $event->channel,
                        'result' => $eventName,
                    ],
                    $eventName === 'failed' ? 'notice' : 'debug'
                );
            });
        }
        Event::listen(JobQueued::class, function ($event): void {
            $job = $event->job;
            $class = match (true) {
                $job instanceof SendQueuedMailable => $job->mailable::class,
                $job instanceof SendQueuedNotifications => $job->notification::class,
                is_object($job) => $job::class,
                default => (string) $job,
            };
            Diagnostics::record(Diagnostics::moduleFor($class), 'jobs', 'job.dispatched', fn (): array => [
                'class' => $class,
                'connection' => $event->connectionName,
                'result' => 'queued',
            ]);
        });
        Event::listen(JobProcessing::class, function (JobProcessing $event): void {
            if ($this->jobs === []) {
                $this->reset();
            }
            $module = Diagnostics::moduleFor($event->job->resolveName());
            $previousModule = Context::get('diagnostics_module');
            $previousComponent = Context::get('diagnostics_component_module');
            $previousJob = Context::get('job_id');
            $previousCorrelation = Context::get('correlation_id');
            Context::forget('diagnostics_component_module');
            Context::add('diagnostics_module', $module);
            Context::add('job_id', (string) ($event->job->uuid() ?? $event->job->getJobId() ?? 'unknown'));
            Context::add('correlation_id', $previousCorrelation ?? (string) Str::uuid());
            $tenantId = $event->job->payload()['tenant_id'] ?? null;
            $this->jobs[spl_object_id($event->job)] = [
                'start' => hrtime(true),
                'previous_module' => $previousModule,
                'previous_component' => $previousComponent,
                'previous_job' => $previousJob,
                'previous_correlation' => $previousCorrelation,
                'correlation_id' => Context::get('correlation_id'),
                'tenant_id' => is_string($tenantId) && preg_match('/^[a-zA-Z0-9_.:-]{1,191}$/D', $tenantId) ? $tenantId : null,
            ];
            $this->job($event, 'started');
        });
        Event::listen(JobProcessed::class, fn ($event) => $this->job($event, 'completed'));
        Event::listen(JobFailed::class, fn ($event) => $this->job($event, 'failed'));
        Event::listen(JobExceptionOccurred::class, function ($event): void {
            if (! $event->job->hasFailed()) {
                $this->job($event, 'retrying');
            }
        });
        Event::listen(Looping::class, function (): void {
            $this->jobs = [];
            $this->requests = [];
            $this->tasks = [];
            Context::forget([
                'job_id',
                'request_id',
                'correlation_id',
                'developer_issue_pipeline',
                'diagnostics_module',
                'diagnostics_component_module',
            ]);
            $this->reset();
        });
        Event::listen(CommandStarting::class, function (CommandStarting $event): void {
            if ($this->commands === []) {
                Diagnostics::resetConsole();
            }
            $module = $this->commandModule($event->command);
            $key = $event->command ?? 'unknown';
            $this->commands[$key][] = [
                'start' => hrtime(true),
                'module' => $module,
                'previous' => Context::get('diagnostics_module'),
                'output' => $this->output,
            ];
            Context::add('diagnostics_module', $module);
            $this->output = $this->canWriteConsole($event->command, $event->input, $event->output) ? $event->output : null;
            $details = ['operation' => $key, 'result' => 'started'];
            Diagnostics::record($module, 'console', 'console.started', fn (): array => $details);

            if ($this->output) {
                Diagnostics::console($module, 'console', 'console.started', $details, $this->output);
            }
        });
        Event::listen(CommandFinished::class, function (CommandFinished $event): void {
            $key = $event->command ?? 'unknown';
            $entry = empty($this->commands[$key]) ? null : array_pop($this->commands[$key]);

            if (empty($this->commands[$key])) {
                unset($this->commands[$key]);
            }
            $module = $entry['module'] ?? Diagnostics::currentModule();
            $eventName = $event->exitCode === 0 ? 'completed' : 'failed';
            $severity = $event->exitCode === 0 ? 'debug' : 'notice';
            $details = [
                'operation' => $key,
                'exit_code' => $event->exitCode,
                'result' => $eventName,
                'duration_ms' => $entry === null ? null : round((hrtime(true) - $entry['start']) / 1000000, 2),
            ];
            Diagnostics::record($module, 'console', 'console.' . $eventName, fn (): array => $details, $severity);

            if ($this->canWriteConsole($event->command, $event->input, $event->output)) {
                Diagnostics::console($module, 'console', 'console.' . $eventName, $details, $event->output, $severity);
            }
            $this->output = $entry['output'] ?? null;
            ($entry['previous'] ?? null) === null ? Context::forget('diagnostics_module') : Context::add('diagnostics_module', $entry['previous']);
        });
        Event::listen(ScheduledTaskStarting::class, function ($event): void {
            $module = Diagnostics::currentModule();
            $command = $event->task->command ?? null;

            if (is_string($command) && preg_match('/artisan[\'"]?\s+[\'"]?([a-z][a-z0-9_:.-]+)/i', $command, $match)) {
                $module = $this->commandModule($match[1]);
            }
            $this->tasks[spl_object_id($event->task)] = ['start' => hrtime(true), 'module' => $module];
            Diagnostics::record($module, 'schedule', 'schedule.started', fn (): array => ['class' => $event->task::class, 'result' => 'started']);
        });

        foreach ([ScheduledTaskFinished::class => 'completed', ScheduledTaskFailed::class => 'failed'] as $class => $result) {
            Event::listen($class, function ($event) use ($result): void {
                $id = spl_object_id($event->task);
                $entry = $this->tasks[$id] ?? null;
                unset($this->tasks[$id]);
                Diagnostics::record($entry['module'] ?? Diagnostics::currentModule(), 'schedule', 'schedule.' . $result, fn (): array => [
                    'class' => $event->task::class,
                    'result' => $result,
                    'exception_class' => isset($event->exception) ? $event->exception::class : null,
                    'duration_ms' => $entry === null ? null : round((hrtime(true) - $entry['start']) / 1000000, 2),
                ], $result === 'failed' ? 'notice' : 'debug');
            });
        }
        Event::listen(RequestSending::class, function ($event): void {
            $module = Diagnostics::currentModule();

            if (! Diagnostics::enabled($module, 'integrations', 'debug', 'started')
                && ! Diagnostics::enabled($module, 'integrations', 'debug', 'completed')
                && ! Diagnostics::enabled($module, 'integrations', 'notice', 'failed')) {
                return;
            }
            // Laravel's HTTP events can use different wrapper instances for one request.
            // Only an opaque key is retained; URLs, bodies and headers never reach logs.
            $key = hash('sha256', $event->request->method() . ':' . $event->request->url());
            $context = Diagnostics::context();

            if (array_sum(array_map('count', $this->requests)) < max(0, (int) config('diagnostics.max_events', 250))) {
                $this->requests[$key][] = [
                    'start' => hrtime(true),
                    'module' => $module,
                    'context' => $context,
                ];
            }
            Diagnostics::record($module, 'integrations', 'integration.started', fn (): array => ['method' => $event->request->method(), 'result' => 'started'], context: $context);
        });

        foreach ([ResponseReceived::class => 'completed', ConnectionFailed::class => 'failed'] as $class => $result) {
            Event::listen($class, function ($event) use ($result): void {
                $key = hash('sha256', $event->request->method() . ':' . $event->request->url());
                $entry = empty($this->requests[$key]) ? null : array_shift($this->requests[$key]);

                if (empty($this->requests[$key])) {
                    unset($this->requests[$key]);
                }
                Diagnostics::record($entry['module'] ?? Diagnostics::currentModule(), 'integrations', 'integration.' . $result, fn (): array => [
                    'method' => $event->request->method(),
                    'result' => $result,
                    'status_code' => isset($event->response) ? $event->response->status() : null,
                    'duration_ms' => $entry === null ? null : round((hrtime(true) - $entry['start']) / 1000000, 2),
                ], $result === 'failed' ? 'notice' : 'debug', $entry['context'] ?? null);
            });
        }
    }

    private function job(object $event, string $result): void
    {
        $id = spl_object_id($event->job);
        $entry = $this->jobs[$id] ?? null;
        $module = Diagnostics::moduleFor($event->job->resolveName());
        $severity = in_array($result, ['failed', 'retrying'], true) ? 'notice' : 'debug';
        $details = [
            'class' => $event->job->resolveName(),
            'connection' => $event->connectionName,
            'attempts' => $event->job->attempts(),
            'result' => $result,
            'duration_ms' => $entry === null ? null : round((hrtime(true) - $entry['start']) / 1000000, 2),
            'exception_class' => isset($event->exception) ? $event->exception::class : null,
        ];
        $context = new ExecutionContext(
            tenantId: $entry['tenant_id'] ?? null,
            jobId: (string) ($event->job->uuid() ?? $event->job->getJobId() ?? 'unknown'),
            correlationId: $entry['correlation_id'] ?? Context::get('correlation_id'),
            release: (string) config('custom.version', 'unknown'),
        );
        Diagnostics::record($module, 'jobs', 'job.' . $result, fn (): array => $details, $severity, $context);

        if ($this->output) {
            Diagnostics::console($module, 'jobs', 'job.' . $result, [...$context->toArray(), ...$details], $this->output, $severity);
        }

        if ($result !== 'started' && $entry !== null) {
            unset($this->jobs[$id]);
            ($entry['previous_module'] ?? null) === null ? Context::forget('diagnostics_module') : Context::add('diagnostics_module', $entry['previous_module']);
            ($entry['previous_component'] ?? null) === null ? Context::forget('diagnostics_component_module') : Context::add('diagnostics_component_module', $entry['previous_component']);
            ($entry['previous_job'] ?? null) === null ? Context::forget('job_id') : Context::add('job_id', $entry['previous_job']);
            ($entry['previous_correlation'] ?? null) === null ? Context::forget('correlation_id') : Context::add('correlation_id', $entry['previous_correlation']);
        }
    }

    private function commandModule(?string $command): string
    {
        // Kernel's existing command registry resolves module ownership once per invocation.
        // No command inputs, arguments or options are logged.
        $prefix = strtolower(explode(':', $command ?? '')[0]);
        $owner = Diagnostics::module($prefix);

        if (is_array(config('diagnostics.modules.' . $owner))) {
            return $owner;
        }
        $policy = app(DiagnosticPolicy::class);

        if (! $policy->any('console', 'started') && ! $policy->any('console', 'completed') && ! $policy->any('console', 'failed', 'notice')
            && ! $policy->any('schedule', 'started') && ! $policy->any('schedule', 'completed') && ! $policy->any('schedule', 'failed', 'notice')) {
            return 'application';
        }

        try {
            $instance = app(Kernel::class)->all()[$command ?? ''] ?? null;

            return $instance ? Diagnostics::moduleFor($instance::class) : 'application';
        } catch (Throwable) {
            return 'application';
        }
    }

    private function canWriteConsole(?string $command, InputInterface $input, OutputInterface $output): bool
    {
        return ! $output->isQuiet() && ! $input->hasParameterOption(['--json', '--raw', '--format'])
            && ! in_array($command, [
                'list',
                'help',
                'completion',
                '_complete',
                'config:cache',
                'route:cache',
                'event:cache',
                'package:discover',
            ], true);
    }

    private function reset(): void
    {
        $recorder = app()->resolved(DiagnosticRecorder::class) ? app(DiagnosticRecorder::class) : null;

        if ($recorder instanceof LazyDiagnostics) {
            $recorder->reset();
        }

        if (app()->resolved(LifecycleDiagnostics::class)) {
            app(LifecycleDiagnostics::class)->reset();
        }
        Diagnostics::resetConsole();
    }
}
