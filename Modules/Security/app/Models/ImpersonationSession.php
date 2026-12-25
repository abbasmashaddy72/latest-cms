<?php

declare(strict_types=1);

namespace Modules\Security\Models;

use Illuminate\Database\Eloquent\Model;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

class ImpersonationSession extends Model
{
    use CentralConnection;

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'actor_key',
        'subject_key',
        'tenant_key',
        'token_hash',
        'redirect_url',
        'reason',
        'expires_at',
        'expires_epoch',
        'active_until_epoch',
        'started_at',
        'ended_at',
    ];

    protected $hidden = [
        'token_hash',
        'reason',
    ];

    protected function casts(): array
    {
        return [
            'reason' => 'encrypted',
            'expires_at' => 'datetime',
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
        ];
    }
}
