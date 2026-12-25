<?php

declare(strict_types=1);

namespace Modules\Security\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Modules\Base\Contracts\ModuleAccess;
use Throwable;

class SecurityHealth
{
    public function inspect(): array
    {
        $checks = [
            'enabled' => config('security.enabled') === true && app(ModuleAccess::class)->decide('security')->allowed(),
            'audit_store' => false,
            'rate_store' => false,
        ];

        try {
            $schema = Schema::connection(config('tenancy.database.central_connection'));
            $checks['audit_store'] = $schema->hasTable('security_events') && $schema->hasTable('blacklisted_ips') && $schema->hasTable('whitelisted_ips');
            Cache::store(config('firewall.cache_store'))->put('security:health', true, 5);
            $checks['rate_store'] = Cache::store(config('firewall.cache_store'))->get('security:health') === true;
        } catch (Throwable) {
            // An exception invalidates both probes; do not return a partial success.
            $checks['audit_store'] = false;
            $checks['rate_store'] = false;
        }

        return [
            'ready' => ! in_array(false, $checks, true),
            'checks' => $checks,
        ];
    }
}
