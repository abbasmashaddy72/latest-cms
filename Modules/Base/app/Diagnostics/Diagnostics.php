<?php

declare(strict_types=1);

namespace Modules\Base\Diagnostics;

use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Context;
use Illuminate\Validation\ValidationException;
use Modules\Base\Contracts\DiagnosticRecorder;
use Modules\Base\Contracts\TenantIdentifier;
use Modules\Base\DTOs\ActorContext;
use Modules\Base\DTOs\ExecutionContext;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/** Lightweight entry point; no actor lookup or payload work when disabled. */
final class Diagnostics
{
    private static bool $collecting = false;

    private static int $consoleEvents = 0;

    public static function enabled(string $module, string $feature, string $severity = 'debug', ?string $event = null): bool
    {
        if (self::$collecting) {
            return false;
        }

        try {
            if (app()->resolved(DiagnosticRecorder::class) && app(DiagnosticRecorder::class) instanceof LazyDiagnostics
                && app(DiagnosticRecorder::class)->exhausted()) {
                return false;
            }
            $module = self::module($module);
            $policy = app(DiagnosticPolicy::class);

            return $policy->enabled($module, $feature, $event) && $policy->accepts($module, $feature, $severity, $event);
        } catch (Throwable) {
            return false;
        }
    }

    public static function record(string $module, string $feature, string $event, Closure $details, string $severity = 'debug', ?ExecutionContext $context = null): bool
    {
        $module = self::module($module);

        if (! self::enabled($module, $feature, $severity, $event)) {
            return false;
        }
        self::$collecting = true;

        try {
            $recorder = app(DiagnosticRecorder::class);

            if ($recorder instanceof LazyDiagnostics && $recorder->exhausted()) {
                return false;
            }
            $context ??= self::context();

            return $recorder->record($module, $feature, $event, $context, $details, $severity);
        } catch (Throwable) {
            return false;
        } finally {
            self::$collecting = false;
        }
    }

    public static function caught(string $module, string $feature, string $event, Throwable $exception): void
    {
        if ($exception instanceof ValidationException
            || $exception instanceof AuthorizationException
            || $exception instanceof ModelNotFoundException
            || $exception instanceof HttpExceptionInterface
                && $exception->getStatusCode() >= 400 && $exception->getStatusCode() < 500) {
            self::record($module, $feature, $event, fn (): array => ['exception_class' => $exception::class, 'result' => 'rejected'], 'notice');

            return;
        }
        self::failure($module, $event, $exception);
    }

    public static function failure(string $module, string $event, Throwable $exception): void
    {
        try {
            app(DiagnosticRecorder::class)->error($module, $event, self::context(), [
                ...SafeExceptionDetails::summary($exception),
                'trace' => SafeExceptionDetails::trace($exception),
                'result' => 'failed',
            ]);
        } catch (Throwable) {
            error_log('Required application failure could not be recorded.');
        }
    }

    /** Console output shares the same event policy and technical metadata whitelist. */
    public static function console(string $module, string $category, string $event, array $details, OutputInterface $output, string $severity = 'debug'): void
    {
        try {
            $policy = app(DiagnosticPolicy::class);

            if (self::$collecting || $output->isQuiet() || ! $policy->console($module, $event, $severity)
                || ! $policy->enabled($module, $category, $event) || ! $policy->accepts($module, $category, $severity, $event)
                || self::$consoleEvents >= max(0, (int) config('diagnostics.console.max_events', 30))) {
                return;
            }
            self::$consoleEvents++;
            $safe = app(Redactor::class)->diagnostic([...self::context()->toArray(), ...$details]);
            $output->writeln('[diagnostics] ' . strtolower($module) . '/' . $category . '/' . $event . ' '
                . json_encode($safe, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), $output::OUTPUT_RAW);
        } catch (Throwable) {
            // Optional output cannot interrupt Artisan or a worker.
        }
    }

    /** Read an already loaded actor; diagnostics never initiate authentication queries. */
    public static function context(): ExecutionContext
    {
        $tenantId = app(TenantIdentifier::class)->id();
        $guardName = auth()->getDefaultDriver();
        $guard = auth()->guard($guardName);
        $actor = method_exists($guard, 'hasUser') && $guard->hasUser() ? $guard->user() : null;

        if ($actor !== null && (method_exists($actor, 'authorizationTenantId')
            ? $actor->authorizationTenantId() !== $tenantId
            : (method_exists($actor, 'authorizationContextId') ? $actor->authorizationContextId() !== $tenantId
                : ($tenantId === null ? in_array($guardName, ['tenant', 'customer', 'sub_agent'], true) : $guardName === 'web')))) {
            $actor = null;
        }
        $requestId = Context::get('request_id')
            ?? (! app()->runningInConsole() && app()->bound('request') ? request()->attributes->get('request_id') : null);

        if (! app()->runningInConsole() && app()->bound('request') && request()->attributes->get('diagnostics_tenant_id') === $tenantId) {
            request()->attributes->set('diagnostics_actor', $actor ? ['id' => (string) $actor->getAuthIdentifier(), 'guard' => $guardName] : null);
        }

        return new ExecutionContext(
            tenantId: $tenantId,
            actor: $actor ? new ActorContext((string) $actor->getAuthIdentifier(), $guardName) : new ActorContext,
            requestId: $requestId,
            jobId: Context::get('job_id'),
            correlationId: Context::get('correlation_id') ?? $requestId,
            release: (string) config('custom.version', 'unknown'),
            panel: ! app()->runningInConsole() && app()->bound('request') ? request()->attributes->get('diagnostics_panel') : null
        );
    }

    public static function currentModule(): string
    {
        $componentModule = Context::get('diagnostics_component_module');

        if (is_string($componentModule)) {
            return $componentModule;
        }

        if (! app()->runningInConsole() && app()->bound('request')) {
            return (string) request()->attributes->get('diagnostics_module', 'application');
        }

        return (string) Context::get('diagnostics_module', 'application');
    }

    public static function module(string $module): string
    {
        return (string) config('diagnostics.aliases.' . strtolower($module), strtolower($module));
    }

    public static function muted(): bool
    {
        return self::$collecting;
    }

    public static function resetConsole(): void
    {
        self::$consoleEvents = 0;
    }

    /** Internal guards are process-local and must never be captured in queue payloads. */
    public static function mute(bool $muted): bool
    {
        $previous = self::$collecting;
        self::$collecting = $muted;

        return $previous;
    }

    public static function moduleFor(string $class): string
    {
        return preg_match('/^Modules\\\\([^\\\\]+)\\\\/', $class, $match) ? strtolower($match[1]) : 'application';
    }
}
