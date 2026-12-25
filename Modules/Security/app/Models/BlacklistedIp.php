<?php

declare(strict_types=1);

namespace Modules\Security\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;
use Modules\Tenant\Models\Tenant;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

class BlacklistedIp extends Model
{
    use CentralConnection;

    protected $fillable = [
        'ip_address',
        'url',
        'reason',
        'tenant_id',
        'blacklisted_at',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'blacklisted_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::deleted(function (self $blacklistedIp) {
            if ($blacklistedIp->ip_address) {
                Cache::store()->forget("blacklist_check_{$blacklistedIp->ip_address}");
            }
        });
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function scopeActive($query)
    {
        return $query->where(function ($q) {
            $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
        });
    }
}
