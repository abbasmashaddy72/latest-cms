<?php

declare(strict_types=1);

namespace Modules\Developer\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IssueAnalysisRequest extends Model
{

    protected $fillable = [
        'developer_issue_id',
        'requested_by',
        'idempotency_key',
        'active_key',
        'origin',
        'status',
        'attempts',
        'claim_token',
        'claimed_until',
        'queued_at',
        'finished_at',
        'failure_code',
        'created_at',
        'updated_at',
    ];

    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'claimed_until' => 'immutable_datetime',
            'queued_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
        ];
    }

    public function issue(): BelongsTo
    {
        return $this->belongsTo(Issue::class, 'developer_issue_id');
    }
}
