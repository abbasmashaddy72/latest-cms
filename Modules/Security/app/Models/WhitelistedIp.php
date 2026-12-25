<?php

declare(strict_types=1);

namespace Modules\Security\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

class WhitelistedIp extends Model
{
    use CentralConnection;

    protected $fillable = [
        'ip_address',
        'reason',
    ];

    protected static function booted(): void
    {
        foreach ([
            'saved',
            'deleted',
        ] as $event) {
            static::$event(fn (self $record) => Cache::store()
                ->forget('http_whitelist_' . $record->ip_address));
        }
    }
}
