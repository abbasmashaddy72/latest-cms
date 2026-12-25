<?php

declare(strict_types=1);

namespace Modules\Developer\Diagnostics;

use Composer\InstalledVersions;
use Illuminate\Support\Facades\Context;
use Modules\Base\Contracts\ContextProvider;
use Modules\Base\Diagnostics\DiagnosticPolicy;
use Modules\Base\Diagnostics\Diagnostics;
use Modules\Base\Diagnostics\Redactor;
use Modules\Base\Diagnostics\SafeExceptionDetails;
use Modules\Base\DTOs\ActorContext;
use Modules\Base\DTOs\ExecutionContext;
use Modules\Base\Modules\ModuleRegistry;
use Modules\Developer\Jobs\AnalyzeIssue;
use Modules\Developer\Jobs\SendIssueEmail;
use Modules\Developer\Models\Issue;
use Modules\Developer\Services\IncidentAlerts;
use Modules\Developer\Services\IssueEmails;
use Modules\Developer\Services\IssueWorkflow;
use Throwable;
use WeakMap;

class IncidentRecorder
{
    private const EXPECTED_QUERY_REASONS = [
        'distinct_settings_groups' => 'Expected low-cost reads of distinct settings groups.',
        'account_liveness_checks' => 'Expected low-cost account-status checks at the authorization boundary.',
    ];

    private bool $recording = false;

    private ?WeakMap $reported = null;

    public function record(string $severity, array $record, ?ExecutionContext $context = null): void
    {
        if (config('diagnostics.database_logging.enabled', true) !== true
            || $this->recording || $severity === 'debug' && ! app(DiagnosticPolicy::class)->enabled((string) ($record['module'] ?? ''), (string) ($record['category'] ?? ''))) {
            return;
        }
        $this->recording = true;
        $previousDiagnostics = Diagnostics::mute(true);

        if (Context::get('developer_issue_pipeline') === true) {
            $record['category'] = 'issue_pipeline';
        }

        try {
            $safe = app(Redactor::class)->diagnostic($record);
            $module = substr((string) ($safe['module'] ?? 'application'), 0, 120);
            $operation = substr((string) ($safe['operation'] ?? 'failure'), 0, 191);
            $context ??= app(ContextProvider::class)->current();
            $registry = app(ModuleRegistry::class)->all();
            $definition = $registry[$module] ?? null;

            if ($definition === null) {
                foreach ($registry as $candidate) {
                    if (strtolower((string) $candidate->moduleName) === $module) {
                        $definition = $candidate;

                        break;
                    }
                }
            }
            $safe['environment'] = [
                'php' => PHP_VERSION,
                'laravel' => app()->version(),
                'filament' => InstalledVersions::getPrettyVersion('filament/filament'),
                'livewire_version' => InstalledVersions::getPrettyVersion('livewire/livewire'),
                'module_version' => $definition?->version ?? 'unknown',
                'release' => $context->release,
            ];
            $details = is_array($safe['details'] ?? null) ? $safe['details'] : [];
            $expectedQuery = $this->expectedQueryReason($severity, $module, $operation, $safe['category'] ?? null, $details);
            $fingerprint = hash('sha256', json_encode([
                $module,
                $operation,
                $context->tenantId,
                $details['exception_class'] ?? $details['failure_code'] ?? '',
                $details['source_file'] ?? '',
                $details['source_line'] ?? 0,
                $details['message_hash'] ?? '',
                ...match ($safe['category'] ?? null) {
                    'performance' => [
                        $details['route_template'] ?? $details['route'] ?? null,
                        $details['method'] ?? null,
                        $details['query_hash'] ?? null,
                        $details['connection'] ?? null,
                        ...($operation === 'request.slow' && $context->tenantId === null
                            && ($details['route'] ?? null) === 'livewire.update' && isset($details['component'])
                            ? [$details['component']] : []),
                    ],
                    'exception', 'job', 'schedule', 'issue_pipeline' => [$details['caller_file'] ?? null, $details['caller_line'] ?? null, $details['technical_symbol'] ?? $details['sqlstate'] ?? null],
                    default => [],
                },
            ], JSON_THROW_ON_ERROR));
            $model = new Issue;
            $issue = $model->getConnection()->transaction(function () use ($model, $fingerprint, $context, $severity, $module, $operation, $safe, $expectedQuery): Issue {
                $issue = $model->newQuery()
                    ->where('fingerprint', $fingerprint)
                    ->lockForUpdate()
                    ->first();
                $issue ??= $model->newQuery()->firstOrCreate(['fingerprint' => $fingerprint], [
                    'kind' => $safe['category'] ?? 'failure',
                    'severity' => $severity,
                    'module' => $module,
                    'tenant_key' => $context->tenantId,
                    'actor_key' => $context->actor->id,
                    'request_key' => $context->requestId,
                    'job_key' => $context->jobId,
                    'release' => $context->release,
                    'operation' => $operation,
                    'status' => $expectedQuery === null ? 'open' : 'ignored',
                    'evidence' => $safe,
                    'first_seen_at' => now(),
                    'last_seen_at' => now(),
                ]);
                $database = $issue->getConnection();

                if (! $issue->wasRecentlyCreated) {
                    $issue = $model->newQuery()
                        ->whereKey($issue->id)
                        ->lockForUpdate()
                        ->firstOrFail();
                    $issue->occurrences++;
                    $issue->last_seen_at = now();
                    $issue->release = $context->release;
                    $issue->evidence = $safe;
                    $issue->request_key = $context->requestId;
                    $issue->job_key = $context->jobId;
                    $issue->actor_key = $context->actor->id;
                    $ranks = [
                        'debug' => 0,
                        'info' => 1,
                        'notice' => 2,
                        'warning' => 3,
                        'error' => 4,
                        'critical' => 5,
                        'alert' => 6,
                        'emergency' => 7,
                    ];

                    if (($ranks[$severity] ?? 0) > ($ranks[$issue->severity] ?? 0)) {
                        $issue->severity = $severity;
                    }

                    if ($expectedQuery === null && in_array($issue->status, ['fixed', 'resolved'], true)) {
                        $issue->status = 'regression';
                    }
                    if ($expectedQuery === null && $issue->status === 'ignored' && $issue->operation === 'query.repeated') {
                        $lastEvent = $database->table('issue_events')
                            ->where('developer_issue_id', $issue->id)
                            ->latest('id')
                            ->first(['developer_id', 'state', 'reason']);
                        if ($lastEvent !== null && $lastEvent->developer_id === null && $lastEvent->state === 'ignored'
                            && in_array($lastEvent->reason, self::EXPECTED_QUERY_REASONS, true)) {
                            $issue->status = 'open';
                            $this->recordQueryDisposition($issue, 'open', 'The repeated query no longer meets the expected-query limits.');
                        }
                    }
                    $issue->save();
                } elseif ($expectedQuery !== null) {
                    $this->recordQueryDisposition($issue, 'ignored', $expectedQuery);
                }
                $database->table('issue_occurrences')->insert([
                    'developer_issue_id' => $issue->id,
                    'release' => $context->release,
                    'request_key' => $context->requestId,
                    'job_key' => $context->jobId,
                    'actor_key' => $context->actor->id,
                    'metadata' => json_encode([
                        'environment' => $safe['environment'],
                        'severity' => $severity,
                        'details' => (array) ($safe['details'] ?? []),
                    ], JSON_THROW_ON_ERROR),
                    'created_at' => now(),
                ]);
                $keep = max(20, min(500, (int) config('diagnostics.retention.occurrences_per_issue', 100)));
                $cutoff = $database->table('issue_occurrences')
                    ->where('developer_issue_id', $issue->id)
                    ->latest('id')
                    ->skip($keep)
                    ->first(['id']);

                if ($cutoff) {
                    $database->table('issue_occurrences')
                        ->where('developer_issue_id', $issue->id)
                        ->where('id', '<=', $cutoff->id)
                        ->delete();
                }

                return $issue;
            }, 3);
            app(IncidentAlerts::class)->enqueue($issue);
        } catch (Throwable) {
            error_log('Developer incident persistence unavailable.');
        } finally {
            $this->recording = false;
            Diagnostics::mute($previousDiagnostics);
        }
    }

    public function message(string $severity, string $message, array $details): void
    {
        if ($this->recording) {
            return;
        }

        if (($details['exception'] ?? null) instanceof Throwable) {
            $this->exception($details['exception'], 'log');

            return;
        }
        $module = is_string($details['module'] ?? null) && preg_match('/^[a-z][a-z0-9_]{0,119}$/D', $details['module']) ? $details['module'] : 'application';
        $operation = is_string($details['event'] ?? null) && preg_match('/^[a-z][a-z0-9_.]{1,150}$/D', $details['event'])
            ? $details['event']
            : (preg_match('/^[a-z][a-z0-9_.:-]{2,150}$/D', $message) ? $message : 'application.error');
        $category = is_string($details['category'] ?? null) && preg_match('/^[a-z][a-z0-9_]{0,90}$/D', $details['category'])
            ? $details['category'] : 'log';
        if ($operation === 'application.error' && ! isset($details['source_file'])) {
            $caller = $this->applicationCaller(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 48));
            $details['source_file'] = $caller['file'] ?? null;
            $details['source_line'] = $caller['line'] ?? null;
        }
        $this->record($severity, [
            'module' => $module,
            'category' => $category,
            'operation' => $operation,
            'details' => [
                ...app(Redactor::class)->diagnostic($details),
                'message_hash' => hash_hmac('sha256', $message, (string) config('app.key')),
            ],
        ]);
    }

    public function exception(Throwable $exception, string $kind = 'exception', ?ExecutionContext $context = null): void
    {
        $this->reported ??= new WeakMap;

        if (isset($this->reported[$exception])) {
            return;
        }
        $this->reported[$exception] = true;

        foreach ($exception->getTrace() as $frame) {
            if (in_array($frame['class'] ?? '', [AnalyzeIssue::class, SendIssueEmail::class, IssueWorkflow::class, IssueEmails::class], true)) {
                $kind = 'issue_pipeline';

                break;
            }
        }

        try {
            $context ??= app(ContextProvider::class)->current();
        } catch (Throwable) {
            error_log('Developer incident context unavailable.');

            return;
        }

        $request = ! app()->runningInConsole() && app()->bound('request') ? request() : null;
        $tenantId = $request?->attributes->get('diagnostics_tenant_id');
        $actor = $request?->attributes->get('diagnostics_actor');
        if (is_string($tenantId) && $tenantId !== $context->tenantId) {
            $context = new ExecutionContext(
                tenantId: $tenantId,
                actor: is_array($actor) && isset($actor['id'], $actor['guard']) ? new ActorContext($actor['id'], $actor['guard']) : new ActorContext,
                requestId: $context->requestId,
                jobId: $context->jobId,
                correlationId: $context->correlationId,
                release: $context->release,
                panel: $request?->attributes->get('diagnostics_panel'),
            );
        }

        $summary = SafeExceptionDetails::summary($exception);
        $trace = SafeExceptionDetails::trace($exception);
        $source = $summary['source_file'];
        $caller = str_starts_with((string) $source, 'vendor/') ? $this->applicationCaller($exception->getTrace()) : null;
        $previous = $exception->getPrevious();

        $this->record('error', [
            ...$context->toArray(),
            'module' => preg_match('#^Modules/([^/]+)/#', (string) ($caller['file'] ?? $source), $matches) ? strtolower($matches[1]) : 'application',
            'category' => $kind,
            'operation' => $kind,
            'details' => [
                ...$summary,
                'failure_code' => 'unhandled_exception',
                'caller_file' => $caller['file'] ?? null,
                'caller_line' => $caller['line'] ?? null,
                'previous_exception' => $previous ? SafeExceptionDetails::summary($previous) : null,
                'route' => $request?->route()?->getName(),
                'route_template' => $request?->route()?->uri(),
                'method' => $request?->method(),
                'trace' => $trace,
            ],
        ], $context);
    }

    private function expectedQueryReason(string $severity, string $module, string $operation, ?string $category, array $details): ?string
    {
        if ($severity !== 'warning' || $module !== 'developer' || $category !== 'performance' || $operation !== 'query.repeated'
            || ($details['query_operation'] ?? null) !== 'select' || ($details['status_code'] ?? null) !== 200
            || ($details['truncated'] ?? true) || ($details['duration_ms'] ?? INF) >= config('diagnostics.thresholds.duration_ms', 1000)
            || ($details['query_count'] ?? INF) >= config('diagnostics.thresholds.queries', 100)
            || ($details['slowest_query_ms'] ?? INF) >= config('diagnostics.thresholds.slow_query_ms', 1000)) {
            return null;
        }

        $count = $details['count'] ?? 0;
        $distinct = $details['distinct_parameter_sets'] ?? 0;
        $sqlMs = $details['group_query_ms'] ?? INF;
        $reason = $details['reason_code'] ?? null;
        $source = $details['source_file'] ?? null;

        return match (true) {
            $reason === 'distinct_settings_groups' && $source === 'Modules/Base/app/Settings/SettingsRepository.php'
                && $count >= 2 && $count <= 12 && $distinct === $count && $sqlMs <= 10 => self::EXPECTED_QUERY_REASONS[$reason],
            $reason === 'account_liveness_checks' && $source === 'Modules/IAM/app/Authorization/ActorBoundary.php'
                && $count >= 2 && $count <= 16 && $distinct === 1 && $sqlMs <= 25 => self::EXPECTED_QUERY_REASONS[$reason],
            default => null,
        };
    }

    private function recordQueryDisposition(Issue $issue, string $status, string $reason): void
    {
        $issue->getConnection()
            ->table('issue_events')
            ->insert([
                'developer_issue_id' => $issue->id,
                'state' => $status,
                'reason' => $reason,
                'created_at' => now(),
            ]);
    }

    /** @return array{file: string, line: int|null}|null */
    private function applicationCaller(array $trace): ?array
    {
        foreach ($trace as $frame) {
            $file = SafeExceptionDetails::safeFile($frame['file'] ?? '');

            if ($file !== null && preg_match('~^(Modules/|app/|routes/)~', $file)
                && ! in_array($file, [
                    'Modules/Developer/app/Diagnostics/IncidentRecorder.php',
                    'Modules/Developer/app/Providers/DeveloperServiceProvider.php',
                ], true)) {
                return ['file' => $file, 'line' => $frame['line'] ?? null];
            }
        }

        return null;
    }
}
