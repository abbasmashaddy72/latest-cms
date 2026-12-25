<?php

declare(strict_types=1);

namespace Modules\Developer\Models;

use Illuminate\Database\Eloquent\Model;

/** @property array<string, mixed> $report */
class ComplianceRun extends Model
{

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
