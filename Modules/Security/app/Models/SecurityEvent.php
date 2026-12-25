<?php

declare(strict_types=1);

namespace Modules\Security\Models;

use Illuminate\Auth\Access\AuthorizationException;
use Modules\Base\Models\BaseModel;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

class SecurityEvent extends BaseModel
{
    use CentralConnection;

    protected $fillable = [
        'event_type',
        'severity',
        'tenant_key',
        'actor_key',
        'subject_type',
        'subject_key',
        'receipt_key',
        'properties',
    ];

    protected function casts(): array
    {
        return ['properties' => 'array'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new AuthorizationException('Security audit records are immutable.'));
        static::deleting(fn () => throw new AuthorizationException('Security audit retention requires the scoped maintenance command.'));
    }

    protected function shouldLogActivity(): bool
    {
        return false;
    }
}
