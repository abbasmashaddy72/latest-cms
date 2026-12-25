<?php

declare(strict_types=1);

namespace Modules\Developer\Models;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Modules\Developer\Services\IssueWorkflow;
use Modules\Tenant\Models\Tenant;
use Modules\Tenant\Services\ModuleManager;
use Modules\Tenant\Services\TenantContext;
use Stancl\Tenancy\Database\Concerns\CentralConnection;
use Throwable;

/**
 * @property-write DateTimeInterface|string|null $last_seen_at
 * @property-read CarbonImmutable $last_seen_at
 */
class Issue extends Model
{
    use CentralConnection;

    protected $fillable = [
        'fingerprint',
        'kind',
        'severity',
        'module',
        'tenant_key',
        'actor_key',
        'request_key',
        'job_key',
        'release',
        'operation',
        'status',
        'occurrences',
        'evidence',
        'first_seen_at',
        'last_seen_at',
        'acknowledged_at',
        'last_alert_at',
        'assigned_developer_id',
        'last_escalation_alert_at',
        'created_at',
        'updated_at',
    ];

    protected function casts(): array
    {
        return [
            'evidence' => 'array',
            'first_seen_at' => 'immutable_datetime',
            'last_seen_at' => 'immutable_datetime',
            'acknowledged_at' => 'immutable_datetime',
            'last_alert_at' => 'immutable_datetime',
            'last_escalation_alert_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saved(function (self $issue): void {
            if (! $issue->wasRecentlyCreated && ! $issue->wasChanged(['severity', 'status', 'release'])) {
                return;
            }
            $id = $issue->getKey();
            $issue->getConnection()->afterCommit(static function () use ($id): void {
                try {
                    app(TenantContext::class)->central(static function () use ($id): void {
                        app(ModuleManager::class)->refreshCurrentContext();
                        $current = self::query()->find($id);

                        if ($current !== null) {
                            app(IssueWorkflow::class)->recorded($current);
                        }
                    });
                } catch (Throwable $exception) {
                    app(IssueWorkflow::class)->operationalFailure('issue.workflow_dispatch_failed', $exception);
                }
            });
        });
    }

    public function scopeCorrelatedTo(Builder $query, string $requestId): Builder
    {
        return $query->where(fn (Builder $matches): Builder => $matches
            ->where('request_key', $requestId)
            ->orWhereIn('id', $this->getConnection()
                ->table('issue_occurrences')
                ->select('developer_issue_id')
                ->where('request_key', $requestId)));
    }

    /** Central-only tenant metadata for an authorized developer issue viewer. */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_key', 'id');
    }

    public function latestAnalysisRequest(): HasOne
    {
        return $this->hasOne(IssueAnalysisRequest::class, 'developer_issue_id')->latestOfMany();
    }
}
