<?php

declare(strict_types=1);

namespace Modules\Developer\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Str;
use Modules\Base\Contracts\AuditEmitter;
use Modules\Base\Contracts\ContextProvider;
use Modules\Base\DTOs\AuditRecord;
use Modules\Developer\Models\Issue;
use Modules\Tenant\Services\ModuleManager;

class DiagnosticRetention
{
    public function preview(): array
    {
        $this->authorizeContext();

        return [
            'issues' => $this->issues()->count(),
            'analyses' => $this->analyses()->count(),
            'occurrences' => $this->occurrences()->count(),
            'security_audit' => 'protected; separate owner retention',
        ];
    }

    public function execute(string $reason, int $limit): array
    {
        validator(compact('reason', 'limit'), ['reason' => 'required|string|min:15|max:1000', 'limit' => 'required|integer|min:1|max:2000'])->validate();
        $this->authorizeContext();
        $database = (new Issue)->getConnection();
        abort_if($database->transactionLevel() > 0, 409, 'Retention must start outside an existing transaction so the audit intent is durable first.');
        $context = app(ContextProvider::class)->current();
        $operation = (string) Str::uuid();
        $audit = app(AuditEmitter::class);
        // Persist the intent before deletion; missing mandatory audit storage blocks pruning.
        $audit->emit(new AuditRecord('developer', 'diagnostics_prune_requested', $context, $operation . ':requested', [
            'reason' => $reason,
            'limit' => $limit,
            'retention' => config('diagnostics.retention'),
        ]));
        $deleted = $database->transaction(function () use ($limit, $database): array {
            $ids = $this->issues()
                ->orderBy('id')
                ->limit($limit)
                ->lockForUpdate()
                ->pluck('id')
                ->all();
            $occurrenceIds = $this->occurrences()
                ->orderBy('id')
                ->limit($limit)
                ->lockForUpdate()
                ->pluck('id')
                ->all();
            $occurrences = $database->table('issue_occurrences')->whereIn('id', $occurrenceIds)->delete();
            $analysisIssues = Issue::query()
                ->whereNotIn('id', $ids)
                ->whereIn('status', ['fixed', 'ignored'])
                ->whereIn('id', $this->analyses()->select('developer_issue_id'))
                ->orderBy('id')
                ->limit($limit)
                ->lockForUpdate()
                ->pluck('id')
                ->all();
            $analysisIds = $this->analyses()
                ->whereIn('developer_issue_id', $analysisIssues)
                ->orderBy('id')
                ->limit($limit)
                ->lockForUpdate()
                ->pluck('id')
                ->all();
            $analyses = (new Issue)
                ->getConnection()
                ->table('issue_analyses')
                ->whereIn('id', $analysisIds)
                ->delete();
            $issues = Issue::query()->whereIn('id', $ids)->delete();

            return compact('issues', 'analyses', 'occurrences');
        }, 3);
        $audit->emit(new AuditRecord('developer', 'diagnostics_prune_completed', $context, $operation . ':completed', $deleted));

        return [...$deleted, 'operation' => $operation];
    }

    private function authorizeContext(): void
    {
        abort_unless(! tenancy()->initialized && app(ModuleManager::class)->isAvailable('developer'), 403);
    }

    private function issues(): Builder
    {
        $debug = max(1, (int) config('diagnostics.retention.debug_days', 7));
        $performance = max(7, (int) config('diagnostics.retention.performance_days', 30));
        $resolved = max(7, (int) config('diagnostics.retention.resolved_days', 90));

        return Issue::query()
            ->where(fn (Builder $query) => $query
                ->where(fn (Builder $q) => $q->where('severity', 'debug')->whereIn('status', ['fixed', 'ignored'])->where('last_seen_at', '<', now()->subDays($debug)))
                ->orWhere(fn (Builder $q) => $q->where('kind', 'performance')->whereIn('status', ['fixed', 'ignored'])->where('last_seen_at', '<', now()->subDays($performance)))
                ->orWhere(fn (Builder $q) => $q->whereIn('status', ['fixed', 'ignored'])->where('last_seen_at', '<', now()->subDays($resolved))));
    }

    /** Retain the most recent occurrence for every resolved incident. Open incidents are untouched. */
    private function occurrences(): QueryBuilder
    {
        $days = max(7, (int) config('diagnostics.retention.occurrence_days', 90));
        $database = (new Issue)->getConnection();

        return $database->table('issue_occurrences as occurrence')
            ->where('occurrence.created_at', '<', now()->subDays($days))
            ->whereIn('occurrence.developer_issue_id', Issue::query()->whereIn('status', ['fixed', 'ignored'])->select('id'))
            ->whereExists(static function (QueryBuilder $query): void {
                $query->selectRaw('1')
                    ->from('issue_occurrences as newer')
                    ->whereColumn('newer.developer_issue_id', 'occurrence.developer_issue_id')
                    ->where(static function (QueryBuilder $query): void {
                        $query->whereColumn('newer.created_at', '>', 'occurrence.created_at')
                            ->orWhere(static function (QueryBuilder $query): void {
                                $query->whereColumn('newer.created_at', 'occurrence.created_at')->whereColumn('newer.id', '>', 'occurrence.id');
                            });
                    });
            });
    }

    private function analyses(): QueryBuilder
    {
        $days = max(7, (int) config('diagnostics.retention.analysis_days', 90));

        return (new Issue)
            ->getConnection()
            ->table('issue_analyses')
            ->where('created_at', '<', now()->subDays($days))
            ->whereIn('developer_issue_id', Issue::query()->whereIn('status', ['fixed', 'ignored'])->select('id'));
    }
}
