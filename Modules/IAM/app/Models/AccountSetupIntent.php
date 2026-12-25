<?php

declare(strict_types=1);

namespace Modules\IAM\Models;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Modules\Base\Models\BaseModel;

/**
 * @property-write DateTimeInterface|string|null $claimed_until
 * @property-read CarbonImmutable|null $claimed_until
 */
class AccountSetupIntent extends BaseModel
{
    use HasUuids;

    protected $fillable = [
        'account_type',
        'account_id',
        'panel_id',
        'broker',
        'credential_hash',
        'status',
        'claim_token',
        'claimed_until',
        'deadline_at',
        'failure_code',
        'history',
        'created_at',
        'updated_at',
    ];

    protected $hidden = ['credential_hash'];

    protected function casts(): array
    {
        return [
            'claimed_until' => 'immutable_datetime',
            'deadline_at' => 'immutable_datetime',
            'history' => 'array',
        ];
    }

    protected function performUpdating(): void
    {
        abort_if($this->isDirty(['account_type', 'account_id', 'panel_id', 'broker', 'credential_hash']), 409);
    }

    protected function shouldLogActivity(): bool
    {
        return false;
    }
}
