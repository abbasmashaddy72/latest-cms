<?php

declare(strict_types=1);

namespace Modules\Developer\Services;

use Carbon\CarbonImmutable;
use Modules\Base\Contracts\SensitiveOperationAudit;
use Modules\Base\Diagnostics\Redactor;
use Modules\Developer\Models\ComplianceFinding;
use Modules\Developer\Models\ComplianceRun;

class ComplianceStore
{
    public function save(array $report): ComplianceRun
    {
        app(DeveloperAccess::class)->authorize('manage_architecture_findings');
        validator($report, [
            'source_hash' => 'required|string|regex:/^[a-f0-9]{64}$/D',
            'analyzer_version' => 'required|string',
            'generated_at' => 'required|date',
            'categories' => 'required|array',
            'findings' => 'present|array|max:10000',
            'findings.*.fingerprint' => 'required|string|regex:/^[a-f0-9]{64}$/D',
            'findings.*.severity' => 'required|in:INFO,IMPROVEMENT,WARNING,ERROR,CRITICAL',
            'findings.*.rule_id' => 'required|string|max:120',
            'findings.*.category' => 'required|string|max:80',
            'findings.*.module' => 'required|string|max:191',
            'findings.*.file' => 'required|string|max:512',
            'findings.*.reason' => 'required|string',
            'findings.*.owner' => 'required|string|max:191',
        ])->validate();
        abort_unless(($report['source_hash'] ?? null) === app(SourceIdentity::class)->hash() && ($report['analyzer_version'] ?? null) === ArchitectureAnalyzer::VERSION && is_array($report['findings'] ?? null), 409, 'Scan no longer matches current source/analyzer.');
        $generated = CarbonImmutable::parse($report['generated_at'] ?? '');
        abort_unless($generated->between(now()->subMinutes(30), now()), 409, 'Scan is stale or future-dated.');
        $model = new ComplianceRun;

        return $model->getConnection()->transaction(function () use ($model, $report): ComplianceRun {
            app(DeveloperAccess::class)->authorize('manage_architecture_findings');
            abort_unless($report['source_hash'] === app(SourceIdentity::class)->hash(), 409, 'Source changed before scan persistence.');
            $run = $model->newQuery()->create([
                'source_hash' => $report['source_hash'],
                'analyzer_version' => $report['analyzer_version'],
                'report' => $report,
                'created_at' => now(),
            ]);

            foreach ($report['findings'] as $finding) {
                $item = ComplianceFinding::firstOrCreate(['fingerprint' => $finding['fingerprint']], [
                    ...array_intersect_key($finding, array_flip(['rule_id', 'category', 'severity', 'module', 'file', 'reason', 'owner'])),
                    'first_seen_at' => now(),
                    'last_seen_at' => now(),
                    'source_hash' => $report['source_hash'],
                ]);
                $item = $item->newQuery()
                    ->whereKey($item->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();
                $status = match (true) {
                    $item->status === 'resolved' => 'regression', $item->status === 'accepted_exception' && (($finding['severity'] ?? null) === 'CRITICAL' || ! $item->exception_expires_at || $item->exception_expires_at->isPast()) => 'open', default => $item->status
                };
                $item->update([
                    ...array_intersect_key($finding, array_flip(['rule_id', 'category', 'severity', 'module', 'file', 'reason'])),
                    'status' => $status,
                    'last_seen_at' => now(),
                    'source_hash' => $report['source_hash'],
                ]);
            }

            return $run;
        });
    }

    public function transition(ComplianceFinding $finding, string $status, string $reason, string $owner, ?string $expires = null): void
    {
        app(DeveloperAccess::class)->authorize('manage_architecture_findings');
        $reason = trim($reason);
        $owner = trim($owner);
        validator(compact('status', 'reason', 'owner', 'expires'), [
            'status' => 'required|in:open,acknowledged,in_progress,resolved,accepted_exception,regression',
            'reason' => 'required|string|min:15|max:5000',
            'owner' => 'required|string|min:3|max:191',
            'expires' => 'nullable|date|after:now|before_or_equal:' . now()->addDays(90)->toIso8601String(),
        ])->validate();
        $reason = app(Redactor::class)->redact(['reason' => $reason])['reason'];
        abort_unless($status !== 'accepted_exception' || $expires !== null && $finding->severity !== 'CRITICAL', 422);
        $observedStatus = $finding->status;
        $observedSource = $finding->source_hash;
        $finding->getConnection()->transaction(function () use ($finding, $status, $reason, $owner, $expires, $observedStatus, $observedSource): void {
            $finding = $finding->newQuery()
                ->whereKey($finding->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            $actor = app(DeveloperAccess::class)->authorize('manage_architecture_findings');
            abort_unless($finding->status === $observedStatus && $finding->source_hash === $observedSource, 409, 'Finding changed; reload before review.');
            abort_unless($status !== 'accepted_exception' || $finding->severity !== 'CRITICAL', 422);

            if ($status === 'resolved') {
                $run = ComplianceRun::query()->latest('id')->first();
                $current = app(SourceIdentity::class)->hash();
                abort_unless($run && $run->source_hash === $current && $run->analyzer_version === ArchitectureAnalyzer::VERSION && $run->created_at->between(now()->subHours((int) config('developer.compliance_evidence_max_age_hours', 24)), now()), 409, 'Resolution needs a current source scan.');
                abort_unless(! in_array($finding->fingerprint, array_column($run->report['findings'] ?? [], 'fingerprint'), true) && ! in_array($run->report['categories'][$finding->category]['status'] ?? 'unknown', ['unknown', 'failed'], true), 409, 'Finding remains present or its category is unverified.');
            }
            $audit = app(SensitiveOperationAudit::class);
            $receipt = $audit->before('developer.compliance_transition', $finding, compact('status', 'reason', 'owner', 'expires'));
            $finding->update([
                'status' => $status,
                'owner' => $owner,
                'exception_reason' => $status === 'accepted_exception' ? $reason : null,
                'exception_expires_at' => $status === 'accepted_exception' ? $expires : null,
            ]);
            $finding->getConnection()->table('compliance_reviews')->insert([
                'finding_id' => $finding->id,
                'developer_id' => $actor->id,
                'status' => $status,
                'reason' => $reason,
                'owner' => $owner,
                'exception_expires_at' => $expires,
                'source_hash' => $finding->source_hash,
                'created_at' => now(),
            ]);
            $audit->completed('developer.compliance_transition', $finding, $receipt);
        });
    }
}
