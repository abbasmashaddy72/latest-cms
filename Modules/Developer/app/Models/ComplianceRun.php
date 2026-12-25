<?php

declare(strict_types=1);

namespace Modules\Developer\Models;

use Illuminate\Database\Eloquent\Model;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/** @property array<string, mixed> $report */
class ComplianceRun extends Model
{
    use CentralConnection;

    public $timestamps = false;

    protected $fillable = [
        'source_hash',
        'analyzer_version',
        'report',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'report' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }
}
