<?php

declare(strict_types=1);

namespace Modules\Developer\Services;

use Illuminate\Support\Str;
use Modules\AI\Contracts\IssueAnalyzer;
use Modules\Base\Diagnostics\Diagnostics;
use Modules\Base\Diagnostics\ModuleLog;
use Modules\Base\Diagnostics\Redactor;
use Modules\Developer\Jobs\AnalyzeIssue;
use Modules\Developer\Jobs\SendIssueEmail;
use Modules\Developer\Models\Issue;
use Modules\Developer\Models\IssueAnalysisRequest;
use Modules\Developer\Models\IssueDelivery;
use Modules\Base\Contracts\ModuleAccess;
use Throwable;

/** Durable central work records separate business incidents from their own failures. */
class IssueWorkflow
{
    public function recorded(Issue $issue): void
    {
        if (in_array($issue->status, ['fixed', 'resolved', 'ignored'], true)
            || in_array($issue->kind, ['issue_pipeline', 'performance'], true)
            || ! in_array($issue->severity, ['warning', 'error', 'critical', 'alert', 'emergency'], true)) {
            return;
        }

        if (config('developer.issue_email.enabled', false) === true) {
            $this->notify($issue, 'created');
        }

        if (config('developer.auto_analyze', false) === true) {
            $this->request($issue);
        }
    }

    public function request(Issue $issue, ?int $actorId = null): IssueAnalysisRequest
    {
        $request = $issue->getConnection()->transaction(function () use ($issue, $actorId): IssueAnalysisRequest {
            $locked = Issue::query()
                ->whereKey($issue->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            $activeKey = hash('sha256', 'issue:' . $locked->id);
            $active = IssueAnalysisRequest::query()->where('active_key', $activeKey)->first();

            if ($actorId !== null) {
                $actor = app(DeveloperAccess::class)->authorize('analyze_developer_issue');
                abort_unless((int) $actor->getKey() === $actorId, 403);
            }

            if ($active !== null) {
                if ($actorId !== null && $active->status === 'blocked') {
                    $active->update([
                        'origin' => 'manual',
                        'requested_by' => $actorId,
                        'status' => 'pending',
                    ]);
                }

                return $active;
            }
            $key = hash('sha256', $actorId === null ? 'auto:' . $locked->id . ':' . $locked->release . ':' . ($locked->status === 'regression' ? 'regression' : 'initial') : (string) Str::uuid());

            return IssueAnalysisRequest::query()
                ->firstOrCreate(['idempotency_key' => $key], [
                    'developer_issue_id' => $locked->id,
                    'requested_by' => $actorId,
                    'active_key' => $activeKey,
                    'origin' => $actorId === null ? 'automatic' : 'manual',
                    'status' => 'pending',
                ]);
        }, 3);
        $request->getConnection()->afterCommit(fn () => $this->dispatchAnalysis((int) $request->id));

        return $request->refresh();
    }

    public function analysisAvailable(): bool
    {
        return app(IssueAnalysisAvailability::class)->available();
    }

    public function dispatchAnalysis(int $id): void
    {
        $request = IssueAnalysisRequest::query()->find($id);

        if ($request === null || ! in_array($request->status, ['pending', 'blocked', 'queued'], true)) {
            return;
        }

        if (($failure = app(IssueAnalysisAvailability::class)->failureCode($request->origin === 'automatic')) !== null) {
            $request->update(['status' => 'blocked', 'failure_code' => $failure]);

            return;
        }
        $claimed = IssueAnalysisRequest::query()
            ->whereKey($id)
            ->where(function ($query): void {
                $query->whereIn('status', ['pending', 'blocked'])
                    ->orWhere(function ($query): void {
                        $query->where('status', 'queued')->where('queued_at', '<', now()->subMinutes(15));
                    });
            })
            ->update([
                'status' => 'queued',
                'queued_at' => now(),
                'failure_code' => null,
            ]);

        if (! $claimed) {
            return;
        }

        try {
            AnalyzeIssue::dispatch($id)->afterCommit();
            Diagnostics::record('developer', 'issue_analysis', 'issue.analysis_dispatched', fn (): array => ['result' => 'queued']);
        } catch (Throwable) {
            IssueAnalysisRequest::query()
                ->whereKey($id)
                ->where('status', 'queued')
                ->update(['status' => 'pending', 'failure_code' => 'queue_unavailable']);
            $this->operationalFailure('issue.analysis_dispatch_failed');
        }
    }

    public function analyze(int $id): void
    {
        $model = new IssueAnalysisRequest;
        $claim = (string) Str::uuid();
        $failure = app(IssueAnalysisAvailability::class)->failureCode((IssueAnalysisRequest::query()->find($id)?->origin) === 'automatic');
        $request = $model->getConnection()->transaction(function () use ($id, $claim, $failure): ?IssueAnalysisRequest {
            $request = IssueAnalysisRequest::query()
                ->whereKey($id)
                ->lockForUpdate()
                ->first();

            if ($request === null || in_array($request->status, ['completed', 'failed', 'cancelled'], true)
                || $request->status === 'running' && $request->claimed_until?->isFuture()) {
                return null;
            }

            if ($failure !== null) {
                $request->update([
                    'status' => 'blocked',
                    'claim_token' => null,
                    'claimed_until' => null,
                    'failure_code' => $failure,
                ]);

                return null;
            }

            if ($request->attempts >= 3) {
                $request->update([
                    'status' => 'failed',
                    'active_key' => null,
                    'claim_token' => null,
                    'claimed_until' => null,
                    'finished_at' => now(),
                    'failure_code' => 'retries_exhausted',
                ]);

                return null;
            }
            $request->update([
                'status' => 'running',
                'claim_token' => $claim,
                'claimed_until' => now()->addSeconds(120),
                'attempts' => $request->attempts + 1,
                'failure_code' => null,
            ]);

            return $request;
        }, 3);

        if ($request === null) {
            return;
        }
        $start = hrtime(true);

        try {
            if (($failure = app(IssueAnalysisAvailability::class)->failureCode($request->origin === 'automatic')) !== null) {
                $this->finish($id, $claim, ['status' => 'blocked', 'failure_code' => $failure]);

                return;
            }

            if ($request->origin === 'manual' && $request->requested_by === null) {
                $this->finish($id, $claim, [
                    'status' => 'cancelled',
                    'active_key' => null,
                    'failure_code' => 'operator_unavailable',
                ]);

                return;
            }

            if ($request->requested_by !== null) {
                if (! auth('web')->onceUsingId($request->requested_by)) {
                    $this->finish($id, $claim, [
                        'status' => 'cancelled',
                        'active_key' => null,
                        'failure_code' => 'operator_unavailable',
                    ]);

                    return;
                }

                if (! app(DeveloperAccess::class)->allows('analyze_developer_issue')) {
                    $this->finish($id, $claim, [
                        'status' => 'cancelled',
                        'active_key' => null,
                        'failure_code' => 'operator_authority_changed',
                    ]);

                    return;
                }
            }
            $issue = $request->issue()->firstOrFail();

            if ($request->origin === 'automatic' && in_array($issue->status, ['fixed', 'resolved', 'ignored'], true)) {
                $this->finish($id, $claim, [
                    'status' => 'cancelled',
                    'active_key' => null,
                    'finished_at' => now(),
                    'failure_code' => 'issue_no_longer_active',
                ]);

                return;
            }
            Diagnostics::record('developer', 'issue_analysis', 'issue.analysis_started', fn (): array => ['attempts' => $request->attempts, 'result' => 'running']);
            $evidence = app(Redactor::class)->diagnostic((array) $issue->evidence);
            $analysis = app(IssueAnalyzer::class)->analyze([
                'kind' => $issue->kind,
                'module' => $issue->module,
                'operation' => $issue->operation,
                'evidence' => $evidence,
            ]);
            validator($analysis, [
                'cause' => 'required|string|max:5000',
                'confidence' => 'required|numeric|between:0,1',
                'solution' => 'required|array|max:20',
                'solution.*' => 'required|string|max:500',
                'verification' => 'required|array|max:20',
                'verification.*' => 'required|string|max:500',
                'risks' => 'required|array|max:20',
                'risks.*' => 'required|string|max:500',
                'patches' => 'sometimes|array|max:3',
                'patches.*' => 'required|array:file,diff',
                'patches.*.file' => [
                    'required',
                    'string',
                    'max:255',
                    'regex:/^(Modules|app|config|database|resources|routes|tests)\/[A-Za-z0-9_\/.\-]+$/',
                    'not_regex:/\.\./',
                ],
                'patches.*.diff' => 'required|string|max:8000',
            ])->validate();
            $safe = app(Redactor::class)->redact(array_intersect_key($analysis, array_flip(['cause', 'confidence', 'solution', 'verification', 'risks', 'patches'])));
            $analysisId = $model->getConnection()->transaction(function () use ($request, $claim, $safe, $analysis, $issue): ?int {
                $locked = IssueAnalysisRequest::query()
                    ->whereKey($request->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($locked->claim_token !== $claim || $locked->status !== 'running') {
                    return null;
                }
                app(ModuleManager::class)->refreshCurrentContext();

                if (! $this->analysisAvailable() || $locked->origin === 'automatic' && config('developer.auto_analyze', false) !== true
                    || $locked->origin === 'manual' && ($locked->requested_by === null || ! app(DeveloperAccess::class)->allows('analyze_developer_issue'))) {
                    $locked->update([
                        'status' => 'cancelled',
                        'active_key' => null,
                        'claim_token' => null,
                        'claimed_until' => null,
                        'failure_code' => 'authority_or_configuration_changed',
                    ]);

                    return null;
                }
                $id = $locked->getConnection()->table('issue_analyses')->insertGetId([
                    'developer_issue_id' => $locked->developer_issue_id,
                    'analysis_request_id' => $locked->id,
                    'developer_id' => $locked->requested_by,
                    'status' => 'review_required',
                    'suggestion' => json_encode($safe, JSON_THROW_ON_ERROR),
                    'provider_metadata' => json_encode(app(Redactor::class)->redact((array) ($analysis['metadata'] ?? [])), JSON_THROW_ON_ERROR),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $locked->update([
                    'status' => 'completed',
                    'active_key' => null,
                    'claim_token' => null,
                    'claimed_until' => null,
                    'finished_at' => now(),
                ]);
                $this->notify($issue, 'analysis_ready', (int) $id);

                return (int) $id;
            }, 3);
            Diagnostics::record('developer', 'issue_analysis', $analysisId === null ? 'issue.analysis_cancelled' : 'issue.analysis_completed', fn (): array => [
                'result' => $analysisId === null ? 'cancelled' : 'review_required',
                'duration_ms' => round((hrtime(true) - $start) / 1000000, 2),
            ], 'info');
        } catch (Throwable $exception) {
            $this->finish($id, $claim, [
                'status' => $request->attempts >= 3 ? 'failed' : 'retrying',
                'active_key' => $request->attempts >= 3 ? null : $request->active_key,
                'finished_at' => $request->attempts >= 3 ? now() : null,
                'failure_code' => 'analysis_failed',
            ]);
            $this->operationalFailure('issue.analysis_failed', $exception);

            throw $exception;
        } finally {
            auth('web')->forgetUser();
        }
    }

    public function notify(Issue $issue, string $event, ?int $analysisId = null): void
    {
        if (config('developer.issue_email.enabled', false) !== true) {
            return;
        }
        $delivery = IssueDelivery::query()
            ->firstOrCreate(['event_key' => hash('sha256', $event . ':' . $issue->id . ':' . ($analysisId ?? 'initial'))], [
                'developer_issue_id' => $issue->id,
                'analysis_id' => $analysisId,
                'event' => $event,
            ]);
        $delivery->getConnection()->afterCommit(fn () => $this->dispatchEmail((int) $delivery->id));
    }

    public function dispatchEmail(int $id): void
    {
        if (config('developer.issue_email.enabled', false) !== true || ! app(ModuleAccess::class)->decide('developer')->allowed()) {
            return;
        }

        if (app(IssueEmails::class)->recipients()['to'] === null) {
            IssueDelivery::query()
                ->whereKey($id)
                ->whereIn('status', ['pending', 'queued', 'blocked'])
                ->update(['status' => 'blocked', 'failure_code' => 'recipient_invalid_or_missing']);

            return;
        }
        $claimed = IssueDelivery::query()
            ->whereKey($id)
            ->where(function ($query): void {
                $query->whereIn('status', ['pending', 'blocked'])
                    ->orWhere(function ($query): void {
                        $query->where('status', 'queued')->where('queued_at', '<', now()->subMinutes(15));
                    });
            })
            ->update([
                'status' => 'queued',
                'queued_at' => now(),
                'failure_code' => null,
            ]);

        if (! $claimed) {
            return;
        }

        try {
            SendIssueEmail::dispatch($id)->afterCommit();
        } catch (Throwable) {
            IssueDelivery::query()
                ->whereKey($id)
                ->where('status', 'queued')
                ->update(['status' => 'pending', 'failure_code' => 'queue_unavailable']);
            $this->operationalFailure('issue.email_dispatch_failed');
        }
    }

    public function operationalFailure(string $event, ?Throwable $exception = null): void
    {
        // Do not feed pipeline failures back into incident creation or AI analysis.
        ModuleLog::write('developer', 'issue_pipeline', $event, 'error', [
            'operation' => $event,
            'exception_class' => $exception ? $exception::class : null,
            'result' => 'failed',
        ]);
    }

    private function finish(int $id, string $claim, array $attributes): void
    {
        IssueAnalysisRequest::query()
            ->whereKey($id)
            ->where('claim_token', $claim)
            ->update([
                ...$attributes,
                'claim_token' => null,
                'claimed_until' => null,
            ]);
    }
}
