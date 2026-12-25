<?php

declare(strict_types=1);

namespace Modules\Developer\Models;

use Illuminate\Database\Eloquent\Model;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

class ArchitectureScanRequest extends Model
{
    use CentralConnection;

    protected $fillable = [
        'requested_by',
        'status',
        'source_hash',
        'analyzer_version',
        'attempts',
        'failure_code',
        'progress_stage',
        'progress_percent',
        'started_at',
        'compliance_run_id',
        'claimed_until',
        'finished_at',
        'created_at',
        'updated_at',
    ];

    protected function casts(): array
    {
        return [
            'claimed_until' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
            'attempts' => 'integer',
            'progress_percent' => 'integer',
            'started_at' => 'immutable_datetime',
        ];
    }
}
