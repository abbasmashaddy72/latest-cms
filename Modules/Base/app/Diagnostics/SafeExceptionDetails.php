<?php

declare(strict_types=1);

namespace Modules\Base\Diagnostics;

use ArgumentCountError;
use ParseError;
use PDOException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;
use TypeError;

/**
 * Extract actionable exception metadata without persisting exception messages,
 * SQL statements, bindings, URLs, or arbitrary application payloads.
 */
final class SafeExceptionDetails
{
    public static function summary(Throwable $exception): array
    {
        $message = $exception->getMessage();
        $sqlstate = self::sqlstate($message);
        $category = self::category($exception, $message, $sqlstate);

        $details = [
            'exception_class' => $exception::class,
            'source_file' => self::safeFile($exception->getFile()),
            'source_line' => $exception->getLine(),
            'error_category' => $category,
        ];

        if ($sqlstate !== null) {
            $details['sqlstate'] = $sqlstate;
        }

        if ($exception instanceof HttpExceptionInterface) {
            $details['status_code'] = $exception->getStatusCode();
        }

        // Only local + debug environments may add *parsed identifiers*.
        // The original exception message must never be written to the log.
        if (config('logging.sanitization.technical_details', false) === true
            && app()->environment('local')) {
            $symbol = self::technicalSymbol($message);

            if ($symbol !== null) {
                $details['technical_symbol'] = $symbol;
            }
        }

        return $details;
    }

    public static function trace(Throwable $exception): array
    {
        $limit = max(0, min(15, (int) config('logging.sanitization.trace_frames', 15)));
        $trace = [];

        foreach (array_slice($exception->getTrace(), 0, $limit) as $frame) {
            $trace[] = [
                'file' => self::safeFile((string) ($frame['file'] ?? '')),
                'line' => isset($frame['line']) ? (int) $frame['line'] : null,
                'class' => (string) ($frame['class'] ?? ''),
                'function' => (string) ($frame['function'] ?? ''),
            ];
        }

        return $trace;
    }

    public static function safeFile(string $file): ?string
    {
        if ($file === '') {
            return null;
        }

        $file = str_replace('\\', '/', $file);
        $root = rtrim(str_replace('\\', '/', base_path()), '/') . '/';

        if (str_starts_with($file, $root)) {
            $relative = substr($file, strlen($root));

            // Log only known PHP source trees; e.g. storage/app/private must
            // never end up in an error report as a filename.
            if (preg_match('~^(?:app|Modules|routes|resources|config|database|tests|vendor)/[A-Za-z0-9_./-]+\.php$~D', $relative)
                && ! str_contains($relative, '../')) {
                return $relative;
            }

            return null;
        }

        $basename = basename($file);

        return preg_match('/^[A-Za-z0-9_.-]+\.php$/D', $basename) ? $basename : null;
    }

    private static function sqlstate(string $message): ?string
    {
        if (preg_match('/\bSQLSTATE\[([A-Z0-9]{5})\]/D', $message, $matches)) {
            return $matches[1];
        }

        return null;
    }

    private static function category(Throwable $exception, string $message, ?string $sqlstate): string
    {
        if ($sqlstate !== null) {
            return match ($sqlstate) {
                '42S22', '42703' => 'database.unknown_column',
                '42S02', '42P01' => 'database.missing_table',
                '23505' => 'database.duplicate_key',
                '23000', '23503' => 'database.constraint_violation',
                '08001', '08006', 'HY000' => 'database.connection_or_driver_failure',
                default => 'database.query_failure',
            };
        }

        if (str_contains($message, 'Database connection [') && str_contains($message, '] not configured')) {
            return 'database.connection_not_configured';
        }

        if ($exception instanceof PDOException) {
            return 'database.driver_failure';
        }

        if (str_contains($message, 'Call to undefined method')) {
            return 'php.undefined_method';
        }

        if (str_contains($message, 'not found') && str_contains($message, 'Class')) {
            return 'php.missing_class';
        }

        if (str_contains($message, 'Target class') && str_contains($message, 'does not exist')) {
            return 'laravel.missing_binding';
        }

        if (str_contains($message, 'View [') && str_contains($message, '] not found')) {
            return 'laravel.missing_view';
        }

        if (str_contains($message, 'Route [') && str_contains($message, '] not defined')) {
            return 'laravel.missing_route';
        }

        if (str_contains($message, 'Undefined array key')) {
            return 'php.undefined_array_key';
        }

        if (str_contains($message, 'Attempt to read property')) {
            return 'php.invalid_property_access';
        }

        if (str_contains($message, 'No query results for model')) {
            return 'laravel.model_not_found';
        }

        if ($exception instanceof ArgumentCountError) {
            return 'php.argument_count_error';
        }

        if ($exception instanceof TypeError) {
            return 'php.type_error';
        }

        if ($exception instanceof ParseError) {
            return 'php.parse_error';
        }

        return 'application.exception';
    }

    private static function technicalSymbol(string $message): ?string
    {
        $patterns = [
            '/Cannot assign [^ ]+ to property ([A-Za-z_\\\\][A-Za-z0-9_\\\\]*::)\$([A-Za-z_][A-Za-z0-9_]*) of type/',
            '/Call to undefined method ([A-Za-z_\\\\][A-Za-z0-9_\\\\]*)::([A-Za-z_][A-Za-z0-9_]*)\(\)/',
            '/Class [\'\"]?([A-Za-z_\\\\][A-Za-z0-9_\\\\]*)[\'\"]? not found/',
            '/Target class \[([A-Za-z_\\\\][A-Za-z0-9_\\\\]*)\] does not exist/',
            '/View \[([A-Za-z_][A-Za-z0-9_.-]*)\] not found/',
            '/Route \[([A-Za-z_][A-Za-z0-9_.:-]*)\] not defined/',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $message, $matches)) {
                $symbol = rtrim($matches[1], ':') . (isset($matches[2]) ? '::' . $matches[2] : '');

                return strlen($symbol) <= 180 ? $symbol : null;
            }
        }

        return null;
    }
}
