<?php

declare(strict_types=1);

namespace Modules\Developer\Models;

use Illuminate\Database\Eloquent\Model;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

class ComplianceFinding extends Model
{
    use CentralConnection;

    protected $fillable = [
        'fingerprint',
        'rule_id',
        'category',
        'severity',
        'module',
        'file',
        'reason',
        'status',
        'owner',
        'exception_reason',
        'exception_expires_at',
        'first_seen_at',
        'last_seen_at',
        'source_hash',
        'created_at',
        'updated_at',
    ];

    protected function casts(): array
    {
        return [
            'first_seen_at' => 'immutable_datetime',
            'last_seen_at' => 'immutable_datetime',
            'exception_expires_at' => 'immutable_datetime',
        ];
    }
}
