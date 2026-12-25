<?php

declare(strict_types=1);

namespace Modules\Developer\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Modules\Base\Contracts\AuditEmitter;
use Modules\Base\Contracts\ContextProvider;
use Modules\Base\DTOs\AuditRecord;
use Modules\Developer\Models\ArchitectureScanRequest;
use Modules\Developer\Models\ComplianceFinding;
use Modules\Developer\Models\ComplianceRun;

class ComplianceRetention
{
    public function preview(): array
    {
        app(DeveloperAccess::class)->authorize('view_architecture_compliance');

        return [
            'eligible_runs' => $this->eligible()->count(),
            'days' => $this->days(),
            'protected' => 'Latest/current scans, reports referenced by scan requests, every finding/review source and all finding/review audit history',
        ];
    }

    public function execute(string $reason, int $limit): array
    {
        app(DeveloperAccess::class)->authorize('view_architecture_compliance');
        app(DeveloperAccess::class)->authorize('manage_developer_retention');
        validator(compact('reason', 'limit'), ['reason' => 'required|string|min:15|max:1000', 'limit' => 'required|integer|min:1|max:500'])->validate();
        $database = (new ComplianceRun)->getConnection();
        abort_if($database->transactionLevel() > 0, 409, 'Retention requires a durable audit intent before deletion.');
        $operation = (string) Str::uuid();
        $audit = app(AuditEmitter::class);
        $context = app(ContextProvider::class)->current();
        $audit->emit(new AuditRecord('developer', 'compliance_prune_requested', $context, $operation . ':requested', [
            'reason' => $reason,
            'limit' => $limit,
            'days' => $this->days(),
        ]));
        $deleted = $database->transaction(function () use ($limit): int {
            app(DeveloperAccess::class)->authorize('view_architecture_compliance');
            app(DeveloperAccess::class)->authorize('manage_developer_retention');
            $ids = $this->eligible()
                ->orderBy('id')
                ->limit($limit)
                ->lockForUpdate()
                ->pluck('id')
                ->all();

            return ComplianceRun::query()->whereKey($ids)->delete();
        }, 3);
        $audit->emit(new AuditRecord('developer', 'compliance_prune_completed', $context, $operation . ':completed', ['runs' => $deleted]));

        return ['runs' => $deleted, 'operation' => $operation];
    }

    private function days(): int
    {
        return (int) validator(['days' => config('diagnostics.retention.compliance_days', 180)], ['days' => 'required|integer|min:7|max:3650'])->validate()['days'];
    }

    private function eligible(): Builder
    {
        $model = new ComplianceRun;

        return $model->newQuery()
            ->where('created_at', '<', now()->subDays($this->days()))
            ->where('id', '!=', $model->newQuery()->max('id') ?? 0)
            ->where('source_hash', '!=', app(SourceIdentity::class)->hash())
            ->whereNotIn('id', ArchitectureScanRequest::query()->whereNotNull('compliance_run_id')->select('compliance_run_id'))
            ->whereNotIn('source_hash', ComplianceFinding::query()->select('source_hash'))
            ->whereNotIn('source_hash', $model->getConnection()->table('compliance_reviews')->select('source_hash'));
    }
}
