<?php

declare(strict_types=1);

namespace Modules\Developer\Models;

use Illuminate\Database\Eloquent\Model;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

class IssueDelivery extends Model
{
    use CentralConnection;

    protected $fillable = [
        'developer_issue_id',
        'analysis_id',
        'event_key',
        'event',
        'status',
        'claim_token',
        'claimed_until',
        'queued_at',
        'sent_at',
        'failure_code',
        'created_at',
        'updated_at',
    ];

    protected function casts(): array
    {
        return [
            'claimed_until' => 'immutable_datetime',
            'queued_at' => 'immutable_datetime',
            'sent_at' => 'immutable_datetime',
        ];
    }
}
