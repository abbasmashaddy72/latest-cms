<?php

declare(strict_types=1);

namespace Modules\Security\Http\Middleware;

use Closure;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use LogicException;
use Modules\Base\Contracts\ContextProvider;
use Modules\Base\Diagnostics\ModuleLog;
use Modules\Base\Http\ErrorResponse;
use Modules\Security\Contracts\RequestTenantScope;
use Modules\Security\Services\SecurityRecorder;
use Modules\Base\Contracts\ModuleAccess;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class RequestFirewall
{
    /**
     * @phpstan-impure
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('security/health')) {
            return $next($request);
        }

        if (config('security.enabled') !== true || ! app(ModuleAccess::class)->decide('security')->allowed()) {
            return ErrorResponse::make($request, 503);
        }
        $ip = (string) $request->ip();
        $tenant = app(ContextProvider::class)->current()->tenantId;

        try {
            $tenant ??= app(RequestTenantScope::class)->resolve($request->getHost());
        } catch (Throwable $exception) {
            ModuleLog::exception('security', 'security', 'firewall_scope_unavailable', $exception);

            return ErrorResponse::make($request, 503);
        }
        $scope = $tenant ?? 'host:' . strtolower($request->getHost());
        $login = $request->is('*/login', 'login') || str_contains(json_encode($request->input('components', [])), 'auth.login');
        $key = 'security:rate:' . hash('sha256', $scope . ':' . $ip . ':' . ($login ? 'login' : 'request'));

        try {
            $cache = Cache::store(config('firewall.cache_store'));
            $limiter = new RateLimiter($cache);
            $maximum = $login ? config('security.login_attempts', 10) : config('security.request_attempts', 300);

            if (! is_int($maximum) || $maximum < 1 || $maximum > 10000) {
                throw new LogicException('Invalid bounded rate configuration.');
            }

            if ($limiter->tooManyAttempts($key, $maximum)) {
                return ErrorResponse::make($request, 429, ['Retry-After' => (string) $limiter->availableIn($key)]);
            }
            $limiter->hit($key, 60);
            $connection = DB::connection(config('tenancy.database.central_connection'));
            $allow = in_array($ip, config('firewall.firewall.whitelist', []), true) || $connection->table('whitelisted_ips')->where('ip_address', $ip)->exists();
            $denied = $connection->table('blacklisted_ips')
                ->where('ip_address', $ip)
                ->where(fn ($query) => $query->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                ->where(fn ($query) => $query->whereNull('tenant_id')
                    ->when($tenant !== null, fn ($query) => $query->orWhere('tenant_id', $tenant)))
                ->exists();
        } catch (Throwable $exception) {
            ModuleLog::exception('security', 'security', 'firewall_policy_store_unavailable', $exception);

            return ErrorResponse::make($request, 503);
        }
        $path = rawurldecode(rawurldecode($request->getPathInfo()));

        if (! $allow && $denied || preg_match('~(?:^|/)\.\.(?:/|$)|/etc/passwd|/proc/self/environ~i', $path)) {
            app(SecurityRecorder::class)->record('firewall.rejected', [
                'ip' => $ip,
                'path_hash' => hash('sha256', $path),
            ]);
            abort(403);
        }

        return $next($request);
    }
}
