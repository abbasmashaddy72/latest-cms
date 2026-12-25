<?php

declare(strict_types=1);

namespace Modules\Security\Diagnostics;

use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\Access\Response as GateResponse;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Modules\Base\Diagnostics\Diagnostics;
use Modules\Base\Diagnostics\ModuleLog;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Opt-in 403 diagnostics. Never writes cookies, session identifiers, form inputs,
 * tokens, or raw request query strings. Never changes the Gate result.
 */
class AccessDenialLogger
{
    private const ATTRIBUTE = '_insure360_denied_gate_checks';

    private const EXCEPTION_STATUS = '_insure360_logged_access_status';

    private const MAX_DENIALS = 40;

    /**
     * Called by the Gate::after listener. Capture the evidence during the check;
     * by the time Laravel renders a 403, the original policy stack is gone.
     *
     * @param array<mixed> $arguments
     */
    public static function gate(Authenticatable $user, string $ability, mixed $result, array $arguments): void
    {
        // The modular policy records a metadata-only denial independently of
        // the detailed, explicit opt-in local access trace below.
        if ($result !== true && ! ($result instanceof GateResponse && $result->allowed())) {
            Diagnostics::record(
                'security',
                'diagnostics',
                'access.gate_denied',
                static fn (): array => ['ability' => $ability, 'result' => 'denied'],
                'notice'
            );
        }
        $denied = $result === false || $result === null
            || ($result instanceof GateResponse && $result->denied());

        if (! $denied || ! self::enabled() || app()->runningInConsole()) {
            return;
        }

        try {
            $request = request();
            $checks = $request->attributes->get(self::ATTRIBUTE, []);

            if (! is_array($checks)) {
                $checks = [];
            }

            $argumentsDescription = [];

            foreach (array_slice($arguments, 0, 3) as $argument) {
                $argumentsDescription[] = is_object($argument)
                    ? $argument::class
                    : (is_string($argument) ? $argument : get_debug_type($argument));
            }

            $checks[] = [
                'ability' => $ability,
                'checked_actor_model' => $user::class,
                'checked_actor_id' => $user->getAuthIdentifier(),
                'result' => $result === null ? 'undefined' : 'denied',
                'arguments' => $argumentsDescription,
                'origin' => self::gateOrigin(),
            ];

            // Keep the most recent checks: sidebar-building denials can
            // otherwise obscure the denial that actually caused the 403.
            $request->attributes->set(self::ATTRIBUTE, array_slice($checks, -self::MAX_DENIALS));
        } catch (Throwable) {
            // A diagnostic hook must never affect authorization.
        }
    }

    public static function exception(Request $request, Throwable $exception): void
    {
        $status = match (true) {
            $exception instanceof HttpExceptionInterface => $exception->getStatusCode(),
            $exception instanceof AuthorizationException => $exception->status() ?? 403,
            $exception instanceof AuthenticationException => 401,
            $exception instanceof TokenMismatchException => 419,
            default => null,
        };

        if (! in_array($status, [401, 403, 419], true)) {
            return;
        }

        $request->attributes->set(self::EXCEPTION_STATUS, $status);

        Diagnostics::record(
            'security',
            'diagnostics',
            'access.exception',
            static fn (): array => ['status_code' => $status, 'exception_class' => $exception::class],
            'notice'
        );

        if ($status === 419) {
            self::logLivewire419($request, $exception);
        }

        self::write($request, 'insure360.access_exception', [
            'status' => $status,
            'exception' => $exception::class,
            'origin' => self::origin($exception),
        ]);
    }

    public static function response(Request $request, Response $response): void
    {
        $status = $response->getStatusCode();

        if ($request->attributes->get(self::EXCEPTION_STATUS) === $status) {
            return;
        }

        if (in_array($status, [401, 403, 419], true)) {
            Diagnostics::record(
                'security',
                'diagnostics',
                'access.denied',
                static fn (): array => ['status_code' => $status],
                'notice'
            );
        }
        $redirectPath = null;

        if (in_array($status, [301, 302, 303, 307, 308], true)) {
            $location = $response->headers->get('Location');
            $path = is_string($location) ? parse_url($location, PHP_URL_PATH) : null;

            if (! is_string($path) || ! preg_match('~(?:^|/)(?:login|two-factor)(?:/|$)~i', $path)) {
                return;
            }

            $redirectPath = $path;
        } elseif (! in_array($status, [401, 403, 419], true)) {
            return;
        }

        self::write($request, 'insure360.access_response', [
            'status' => $status,
            'redirect_path' => $redirectPath,
        ]);
    }

    /** Add a short, fixed reason at a known denial site without changing its response. */
    public static function reason(Request $request, string $reason, array $details = []): void
    {
        Diagnostics::record(
            'security',
            'diagnostics',
            'access.reason',
            static fn (): array => ['reason_code' => $reason, 'result' => 'denied'],
            'notice'
        );
        self::write($request, 'insure360.access_denial_reason', [
            'reason' => $reason,
            ...$details,
        ]);
    }

    /** Diagnose CSRF failures without recording session IDs, tokens or widget parameters. */
    private static function logLivewire419(Request $request, Throwable $exception): void
    {
        if (! self::enabled() || ! $request->routeIs('livewire.update')) {
            return;
        }

        try {
            $session = $request->hasSession() ? $request->session() : null;
            $submitted = $request->input('_token');
            $submitted = is_string($submitted) ? $submitted : $request->header('X-CSRF-TOKEN');
            $expected = $session?->token();
            $match = is_string($submitted) && is_string($expected)
                ? (hash_equals($expected, $submitted) ? 'match' : 'mismatch')
                : 'unavailable';

            $components = [];

            foreach (array_slice((array) $request->input('components', []), 0, 12) as $component) {
                if (! is_array($component)) {
                    continue;
                }

                $snapshot = json_decode((string) ($component['snapshot'] ?? ''), true);
                $name = is_array($snapshot) ? ($snapshot['memo']['name'] ?? null) : null;
                $calls = array_map(
                    static fn (array $call): string => (string) ($call['method'] ?? ''),
                    array_filter((array) ($component['calls'] ?? []), 'is_array'),
                );

                if (is_string($name)) {
                    $components[] = preg_replace('/[^a-zA-Z0-9._-]/', '', substr($name, 0, 128))
                        . ':' . implode(',', array_slice($calls, 0, 5));
                }
            }

            // Only safe categorical data is retained; no CSRF tokens or session IDs.
            ModuleLog::write('security', 'security', 'livewire_419', 'warning', [
                'component' => implode('|', $components) ?: 'unknown',
                'result' => $match,
                'session_present' => $session !== null,
                'exception_class' => $exception::class,
            ]);
        } catch (Throwable) {
            // Logging must never interfere with exception handling.
        }
    }

    private static function write(Request $request, string $event, array $details): void
    {
        if (! self::enabled()) {
            return;
        }

        try {
            $tenantId = null;

            if (function_exists('tenancy') && tenancy()->initialized) {
                $tenantId = (string) tenant()->getTenantKey();
            }

            $sessionTenantId = null;
            $hasTenantGuardKey = null;

            if ($request->hasSession()) {
                $session = $request->session();
                $sessionTenantId = $session->get('_tenant_id');
                $hasTenantGuardKey = false;

                foreach (array_keys($session->all()) as $key) {
                    if (str_starts_with($key, 'login_tenant_')) {
                        $hasTenantGuardKey = true;

                        break;
                    }
                }
            }

            $panel = Filament::getCurrentOrDefaultPanel();
            $panelId = $panel?->getId();
            $guardName = $panel?->getAuthGuard() ?? auth()->getDefaultDriver();
            $user = auth()->guard($guardName)->user();
            $roles = null;

            if ($user !== null && method_exists($user, 'getRoleNames')) {
                try {
                    $roles = $user->getRoleNames()
                        ->take(20)
                        ->values()
                        ->all();
                } catch (Throwable) {
                    // A role lookup failure must not suppress the 403 trace.
                }
            }

            $checks = $request->attributes->get(self::ATTRIBUTE, []);
            $traceId = $request->attributes->get('_insure360_access_trace_id');

            if (! is_string($traceId)) {
                $traceId = bin2hex(random_bytes(6));
                $request->attributes->set('_insure360_access_trace_id', $traceId);
            }

            ModuleLog::write('security', 'security', str_replace('insure360.', '', $event), 'warning', [
                'trace_id' => $traceId,
                'method' => $request->method(),
                'route' => $request->route()?->getName(),
                'route_uri' => $request->route()?->uri(),
                'route_action' => $request->route()?->getActionName(),
                'host' => $request->getHost(),
                'panel' => $panelId,
                'guard' => $guardName,
                'actor_model' => $user !== null ? $user::class : null,
                'actor_id' => $user?->getAuthIdentifier(),
                'actor_roles' => $roles,
                'tenant_id' => $tenantId,
                'session_present' => $request->hasSession(),
                'session_cookie_present' => $request->cookies->has(config('session.cookie')),
                'session_tenant_marker_present' => $sessionTenantId !== null,
                'session_tenant_matches' => $tenantId !== null && $sessionTenantId !== null
                    ? (string) $sessionTenantId === $tenantId : null,
                'tenant_login_key_present' => $hasTenantGuardKey,
                'denied_gate_checks' => is_array($checks) ? $checks : [],
                'denied_gate_check_limit' => self::MAX_DENIALS,
                ...$details,
            ]);
        } catch (Throwable) {
            // Diagnostics must never alter or interrupt authentication.
        }
    }

    private static function enabled(): bool
    {
        // Detailed access tracing follows the two global diagnostics controls.
        // The security category is maintained in config/module_logging.php.
        return config('diagnostics.enabled') === true
            && config('module_logging.categories.security') === true
            && in_array((string) config('diagnostics.level'), ['debug', 'info', 'notice', 'warning'], true);
    }

    private static function gateOrigin(): ?string
    {
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 28) as $frame) {
            $file = $frame['file'] ?? null;

            if (! is_string($file)) {
                continue;
            }

            $relative = str_replace('\\', '/', str_replace(base_path() . DIRECTORY_SEPARATOR, '', $file));

            if ((str_starts_with($relative, 'Modules/') || str_starts_with($relative, 'app/'))
                && ! in_array($relative, [
                    'Modules/Security/app/Diagnostics/AccessDenialLogger.php',
                    'app/Providers/AppServiceProvider.php',
                ], true)) {
                return $relative . ':' . (int) ($frame['line'] ?? 0);
            }
        }

        return null;
    }

    private static function origin(Throwable $exception): string
    {
        $frames = [
            ['file' => $exception->getFile(), 'line' => $exception->getLine()],
            ...$exception->getTrace(),
        ];

        foreach ($frames as $frame) {
            $file = $frame['file'] ?? null;

            if (! is_string($file)) {
                continue;
            }

            $relative = str_replace('\\', '/', str_replace(base_path() . DIRECTORY_SEPARATOR, '', $file));

            if (str_starts_with($relative, 'Modules/') || str_starts_with($relative, 'app/')
                || str_contains($relative, 'vendor/stancl/tenancy/')) {
                return $relative . ':' . (int) ($frame['line'] ?? 0);
            }
        }

        return class_basename($exception);
    }
}
