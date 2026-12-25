<?php

declare(strict_types=1);

namespace Modules\Base\Diagnostics;

use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

/** Structured operational records; all categories are defined in config, not .env. */
final class ModuleLog
{
    /** Captures a caught exception without logging its message or application payload. */
    public static function exception(string $module, string $category, string $event, Throwable $exception, string $level = 'error', array $context = []): void
    {
        self::write($module, $category, $event, $level, [
            ...$context,
            ...SafeExceptionDetails::summary($exception),
            'trace' => SafeExceptionDetails::trace($exception),
            'result' => 'failed',
        ]);
    }

    /** For security/audit warnings which must survive optional diagnostic switches. */
    public static function required(string $module, string $category, string $event, string $level = 'warning', array $context = []): void
    {
        self::writeInternal($module, $category, $event, $level, $context, true);
    }

    public static function write(string $module, string $category, string $event, string $level = 'info', array $context = []): void
    {
        self::writeInternal($module, $category, $event, $level, $context, false);
    }

    private static function writeInternal(string $module, string $category, string $event, string $level, array $context, bool $mandatory): void
    {
        if (! preg_match('/^[a-z][a-z0-9_]*$/D', $module)
            || ! preg_match('/^[a-z][a-z0-9_]*$/D', $category)
            || ! preg_match('/^[a-z][a-z0-9_.]*$/D', $event)) {
            throw new InvalidArgumentException('Invalid operational log identifier.');
        }
        $ranks = [
            'debug' => 100,
            'info' => 200,
            'notice' => 250,
            'warning' => 300,
            'error' => 400,
            'critical' => 500,
            'alert' => 550,
            'emergency' => 600,
        ];

        if (! isset($ranks[$level])) {
            throw new InvalidArgumentException('Invalid operational log level.');
        }
        $required = $mandatory || $ranks[$level] >= $ranks['error'];
        $configuredLevel = (string) config('diagnostics.level', 'warning');

        if (! $required && (
            config('diagnostics.enabled') !== true
            || config('module_logging.categories.' . $category, false) !== true
            || ! isset($ranks[$configuredLevel])
            || $ranks[$level] < $ranks[$configuredLevel]
        )) {
            return;
        }

        // Startup and failed-job logs must still reach the normal logger when
        // actor/tenant context cannot be resolved safely.
        try {
            $execution = Diagnostics::context()->toArray();
        } catch (Throwable) {
            $execution = [];
        }

        try {
            $safeContext = app(Redactor::class)->diagnostic($context);
            Log::log($level, $module . '.' . $category . '.' . $event, [
                ...$execution,
                ...$safeContext,
                'module' => $module,
                'category' => $category,
                'feature' => $category,
                'event' => $event,
                'operation' => $safeContext['operation'] ?? $event,
                'outcome' => (string) ($safeContext['outcome'] ?? $safeContext['result'] ?? ($ranks[$level] >= $ranks['error'] ? 'failed' : 'observed')),
            ]);
        } catch (Throwable) {
            // Logging must never interrupt business operations or obscure an error.
            if ($required) {
                error_log('Required operational log could not be recorded.');
            }
        }
    }
}
