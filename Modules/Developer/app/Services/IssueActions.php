<?php

declare(strict_types=1);

namespace Modules\Developer\Services;

use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Modules\Base\Contracts\SensitiveOperationAudit;
use Modules\Base\Diagnostics\ModuleLog;
use Modules\Base\Diagnostics\Redactor;
use Modules\Developer\Models\Issue;
use Modules\Developer\Models\IssueDelivery;
use Throwable;

class IssueActions
{
    public function transition(Issue $issue, string $status, string $reason, ?string $commit = null, array $metrics = []): void
    {
        $actor = app(DeveloperAccess::class)->authorize('manage_developer_issues');
        validator(compact('status', 'reason', 'commit'), [
            'status' => 'required|in:open,acknowledged,escalated,investigating,fix_proposed,fixed,ignored,regression',
            'reason' => 'required|string|min:15|max:5000',
            'commit' => 'nullable|string|max:191',
        ])->validate();

        if ($status === 'fixed' && ! filled($commit) && ! isset($metrics['after'])) {
            throw ValidationException::withMessages(['commit' => 'A fixed issue needs a traceable change reference or measured verification evidence.']);
        }
        $metrics = validator($metrics, [
            'before' => 'nullable|array:duration_ms,query_count,peak_memory_bytes',
            'after' => 'nullable|array:duration_ms,query_count,peak_memory_bytes',
            'before.*' => 'nullable|numeric|min:0|max:1000000000000',
            'after.*' => 'nullable|numeric|min:0|max:1000000000000',
            'ai_analysis_id' => 'nullable|integer|min:1',
        ])->validate();
        $expectedStatus = $issue->status;
        $issue->getConnection()->transaction(function () use ($issue, $status, $reason, $commit, $metrics, $actor, $expectedStatus): void {
            $locked = Issue::query()
                ->whereKey($issue->id)
                ->lockForUpdate()
                ->firstOrFail();
            app(DeveloperAccess::class)->authorize('manage_developer_issues');
            abort_unless($locked->status === $expectedStatus, 409, 'The incident changed; reload before submitting remediation.');

            if (isset($metrics['ai_analysis_id'])) {
                abort_unless($locked->getConnection()->table('issue_analyses')->where('developer_issue_id', $locked->id)->where('id', $metrics['ai_analysis_id'])->exists(), 422);
            }
            $audit = app(SensitiveOperationAudit::class);
            $receipt = $audit->before('developer.issue_transition', $locked, ['state' => $status]);
            $locked->update([
                'status' => $status,
                'assigned_developer_id' => $actor->getKey(),
                'acknowledged_at' => $status === 'acknowledged' ? now() : $locked->acknowledged_at,
            ]);
            $locked->getConnection()->table('issue_events')->insert([
                'developer_issue_id' => $locked->id,
                'developer_id' => $actor->getKey(),
                'state' => $status,
                'reason' => app(Redactor::class)->redact(['reason' => $reason])['reason'],
                'commit_reference' => $commit,
                'metrics' => json_encode(app(Redactor::class)->redact($metrics), JSON_THROW_ON_ERROR),
                'created_at' => now(),
            ]);
            $audit->completed('developer.issue_transition', $locked, $receipt);
        });

        if ($status === 'escalated') {
            try {
                app(IncidentAlerts::class)->enqueue($issue->fresh());
            } catch (Throwable) {
                ModuleLog::write('developer', 'issues', 'escalation_alert_failed', 'warning', [
                    'module' => 'developer',
                    'category' => 'alerts',
                    'operation' => 'issue.escalate',
                    'issue_id' => $issue->getKey(),
                    'result' => 'failed',
                ]);
            }
        }
    }

    public function explanation(Issue $issue): array
    {
        app(DeveloperAccess::class)->authorize();

        return [
            'status' => 'manual_verification_required',
            'cause' => match ($issue->kind) {
                'performance' => 'A recorded duration or query threshold was exceeded.', 'job' => 'A queued operation failed; inspect its idempotency and tenant context before retry.', default => 'An owned operation reported a failure.'
            },
            'solution' => [
                'Reproduce using the same module and release in an isolated environment.',
                'Review the sanitized evidence and inspect the owned source.',
                'Apply the smallest authorized correction.',
                'Compare before/after metrics and record verification before marking fixed.',
            ],
            'evidence' => $issue->evidence,
        ];
    }

    public function analyze(Issue $issue): array
    {
        $actor = app(DeveloperAccess::class)->authorize('analyze_developer_issue');
        $failure = app(IssueAnalysisAvailability::class)->failureCode();

        // A disabled/misconfigured provider is not a submitted job and must not
        // consume a rate-limit slot or manufacture another blocked record.
        if ($failure !== null) {
            return [
                'status' => 'unavailable',
                'failure_code' => $failure,
                'reason' => IssueAnalysisAvailability::description($failure),
            ];
        }

        abort_unless(RateLimiter::attempt('developer:analysis:' . $actor->getKey(), 3, fn (): bool => true, 3600), 429);
        $request = app(IssueWorkflow::class)->request($issue, (int) $actor->getKey());

        return [
            'status' => $request->status,
            'reason' => $request->status === 'blocked' ? IssueAnalysisAvailability::description($request->failure_code) : __('developer::messages.issue.analysis_queued'),
        ];
    }

    public function reviewDelivery(Issue $issue, int $deliveryId, string $disposition, string $reason): void
    {
        app(DeveloperAccess::class)->authorize('manage_developer_issues');
        validator(compact('deliveryId', 'disposition', 'reason'), [
            'deliveryId' => 'required|integer|min:1',
            'disposition' => 'required|in:confirm_sent,retry',
            'reason' => 'required|string|min:15|max:1000',
        ])->validate();
        $issue->getConnection()->transaction(function () use ($issue, $deliveryId, $disposition, $reason): void {
            $actor = app(DeveloperAccess::class)->authorize('manage_developer_issues');
            $delivery = IssueDelivery::query()
                ->where('developer_issue_id', $issue->id)
                ->whereKey($deliveryId)
                ->lockForUpdate()
                ->firstOrFail();
            abort_unless($delivery->status === 'delivery_uncertain', 409);
            $audit = app(SensitiveOperationAudit::class);
            $receipt = $audit->before('developer.delivery_review', $issue, ['delivery_id' => $deliveryId, 'disposition' => $disposition]);
            $delivery->update([
                'status' => $disposition === 'confirm_sent' ? 'sent' : 'pending',
                'sent_at' => $disposition === 'confirm_sent' ? now() : null,
                'claim_token' => null,
                'claimed_until' => null,
                'failure_code' => $disposition === 'confirm_sent' ? 'operator_confirmed_delivery' : 'operator_requested_retry',
            ]);
            $issue->getConnection()
                ->table('issue_events')
                ->insert([
                    'developer_issue_id' => $issue->id,
                    'developer_id' => $actor->getKey(),
                    'state' => 'mail_' . $disposition,
                    'reason' => app(Redactor::class)->redact(['reason' => $reason])['reason'],
                    'metrics' => json_encode(['delivery_id' => $deliveryId], JSON_THROW_ON_ERROR),
                    'created_at' => now(),
                ]);
            $audit->completed('developer.delivery_review', $issue, $receipt);

            if ($disposition === 'retry') {
                $delivery->getConnection()->afterCommit(fn () => app(IssueWorkflow::class)->dispatchEmail($deliveryId));
            }
        }, 3);
    }

    public function reviewAnalysis(Issue $issue, int $analysisId, string $disposition, string $reason): void
    {
        app(DeveloperAccess::class)->authorize('manage_developer_issues');
        validator(compact('analysisId', 'disposition', 'reason'), [
            'analysisId' => 'required|integer|min:1',
            'disposition' => 'required|in:accepted_for_testing,rejected,superseded',
            'reason' => 'required|string|min:15|max:5000',
        ])->validate();
        $issue->getConnection()->transaction(function () use ($issue, $analysisId, $disposition, $reason): void {
            $locked = Issue::query()
                ->whereKey($issue->id)
                ->lockForUpdate()
                ->firstOrFail();
            $actor = app(DeveloperAccess::class)->authorize('manage_developer_issues');
            $database = $locked->getConnection();
            $analysis = $database->table('issue_analyses')
                ->where('developer_issue_id', $locked->id)
                ->where('id', $analysisId)
                ->lockForUpdate()
                ->first();
            abort_unless($analysis !== null, 404);
            abort_unless($analysis->status === 'review_required', 409, 'Analysis disposition is already recorded.');
            $audit = app(SensitiveOperationAudit::class);
            $receipt = $audit->before('developer.analysis_review', $locked, ['analysis_id' => $analysisId, 'disposition' => $disposition]);
            $database->table('issue_analyses')->where('id', $analysisId)->update(['status' => $disposition, 'updated_at' => now()]);
            $database->table('issue_events')->insert([
                'developer_issue_id' => $locked->id,
                'developer_id' => $actor->getKey(),
                'state' => 'ai_' . $disposition,
                'reason' => app(Redactor::class)->redact(['reason' => $reason])['reason'],
                'metrics' => json_encode(['analysis_id' => $analysisId, 'verification' => 'unverified; disposition never applies code'], JSON_THROW_ON_ERROR),
                'created_at' => now(),
            ]);
            $audit->completed('developer.analysis_review', $locked, $receipt);
        });
    }
}
