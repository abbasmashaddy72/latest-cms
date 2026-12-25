<?php

declare(strict_types=1);

namespace Modules\Developer\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Modules\Tenant\Models\Tenant;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/**
 * @property-read Tenant|null $tenant
 * @property string $id
 * @property string $task_key
 * @property string $description
 * @property string|null $module
 * @property string $status
 * @property string $trigger
 * @property string|null $tenant_id
 * @property Carbon|null $created_at
 * @property CarbonImmutable $started_at
 * @property CarbonImmutable|null $finished_at
 * @property int|null $duration_ms
 * @property int|null $exit_code
 * @property string|null $failure_type
 */
class ScheduleExecution extends Model
{
    use CentralConnection;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'task_key',
        'description',
        'module',
        'expression',
        'timezone',
        'status',
        'trigger',
        'tenant_id',
        'started_at',
        'finished_at',
        'duration_ms',
        'exit_code',
        'failure_type',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
            'duration_ms' => 'integer',
            'exit_code' => 'integer',
        ];
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }
}
