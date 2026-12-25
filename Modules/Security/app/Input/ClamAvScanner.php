<?php

declare(strict_types=1);

namespace Modules\Security\Input;

use Modules\Base\Diagnostics\ModuleLog;
use Modules\Security\Contracts\MalwareScanner;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;
use Throwable;

class ClamAvScanner implements MalwareScanner
{
    public function clean(string $path): bool
    {
        if (! config('security.scanner.enabled', false)) {
            return $this->reject('scanner_disabled');
        }

        $binary = (string) config('security.scanner.binary', '/usr/bin/clamscan');

        if (! str_starts_with($binary, '/') || ! is_file($binary) || ! is_executable($binary)) {
            return $this->reject('scanner_binary_unavailable');
        }

        $resolved = realpath($path);

        if ($resolved === false || ! is_file($resolved) || ! is_readable($resolved)) {
            return $this->reject('scanner_input_unavailable');
        }

        $maximum = max(1, min(20 * 1024 * 1024, (int) config('security.upload_max_bytes', 20 * 1024 * 1024)));
        $size = @filesize($resolved);

        if ($size === false || $size <= 0 || $size > $maximum) {
            return $this->reject('scanner_input_invalid_size');
        }

        // Validate the current *daily* signature release, not the historical
        // publication dates of main.cvd and bytecode.cvd. ClamAV's age option
        // can reject otherwise updated databases; scanner errors still fail shut.
        $databaseDirectory = (string) config('security.scanner.database_directory', '/var/lib/clamav');
        $databaseFailure = $this->dailyDatabaseFailure($databaseDirectory);

        if ($databaseFailure !== null) {
            return $this->reject($databaseFailure);
        }

        // Loading ClamAV signatures alone can exceed the old 10-second default.
        $timeout = max(10, min(120, (int) config('security.scanner.timeout_seconds', 60)));
        $process = new Process([
            $binary,
            '--no-summary',
            '--infected',
            '--alert-exceeds-max=yes',
            '--alert-encrypted=yes',
            '--max-filesize=' . $maximum,
            '--max-scansize=' . ($maximum * 4),
            '--max-files=100',
            '--max-recursion=10',
            '--max-scantime=' . ($timeout * 1000),
            '--database=' . $databaseDirectory,
            $resolved,
        ], timeout: $timeout);

        try {
            $exitCode = $process->run();
        } catch (ProcessTimedOutException) {
            return $this->reject('scanner_timeout');
        } catch (Throwable $exception) {
            return $this->reject('scanner_process_error', exceptionClass: $exception::class);
        }

        if ($exitCode === 0) {
            return true;
        }

        // Interpret only known ClamAV error fragments; never log raw subprocess output.
        $output = strtolower($process->getErrorOutput() . ' ' . $process->getOutput());
        $code = match (true) {
            $exitCode === 1 => 'scanner_detection',
            str_contains($output, 'no supported database files'),
            str_contains($output, 'can\'t load any database'),
            str_contains($output, 'no database files found') => 'scanner_definitions_missing',
            str_contains($output, 'unknown option'),
            str_contains($output, 'unrecognized option'),
            str_contains($output, 'invalid option') => 'scanner_option_unsupported',
            str_contains($output, 'permission denied') => 'scanner_permission_denied',
            default => 'scanner_engine_error',
        };

        return $this->reject($code, $exitCode);
    }

    /**
     * Check the signed database release's timestamp, never the file mtime.
     * ClamAV itself verifies database signatures when the scan runs.
     *
     * @return null|string A safe failure code or null when current.
     */
    private function dailyDatabaseFailure(string $directory, int $maxAgeDays = 7, ?int $now = null): ?string
    {
        if (! str_starts_with($directory, '/') || ! is_dir($directory)) {
            return 'scanner_definitions_missing';
        }

        $now ??= time();
        $database = null;

        foreach (['daily.cvd', 'daily.cld'] as $filename) {
            $file = rtrim($directory, '/') . '/' . $filename;

            if (! is_file($file)) {
                continue;
            }

            $handle = null;

            try {
                $handle = @fopen($file, 'rb');
                $header = is_resource($handle) ? @fread($handle, 512) : false;
            } catch (Throwable) {
                $header = false;
            } finally {
                if (is_resource($handle)) {
                    fclose($handle);
                }
            }

            // FreshClam-produced .cvd and .cld files both have CVD headers.
            if (! is_string($header) || ! str_starts_with($header, 'ClamAV-VDB:')) {
                return 'scanner_definitions_invalid';
            }

            $fields = explode(':', $header);
            $version = isset($fields[2]) && ctype_digit(trim($fields[2]))
                ? (int) trim($fields[2])
                : 0;
            $timestamp = isset($fields[8]) && ctype_digit(trim($fields[8]))
                ? (int) trim($fields[8])
                : 0;

            if ($version <= 0 || $timestamp <= 0) {
                return 'scanner_definitions_invalid';
            }

            // FreshClam can leave both formats during an update; ClamAV
            // selects the release with the higher version.
            if ($database === null || $version > $database['version']) {
                $database = ['version' => $version, 'timestamp' => $timestamp];
            }
        }

        if ($database === null) {
            return 'scanner_definitions_missing';
        }

        if ($database['timestamp'] > $now + 3600) {
            return 'scanner_definitions_invalid';
        }

        if ($now - $database['timestamp'] > max(1, $maxAgeDays) * 86400) {
            return 'scanner_definitions_stale';
        }

        return null;
    }

    private function reject(string $code, ?int $exitCode = null, ?string $exceptionClass = null): bool
    {
        // All keys/values here are in the diagnostics sanitizer's safe allowlist.
        ModuleLog::required('security', 'security', 'scanner.failed', 'warning', [
            'module' => 'security',
            'category' => 'scanner',
            'operation' => 'file_scan',
            'failure_code' => $code,
            'exit_code' => $exitCode,
            'exception_class' => $exceptionClass,
        ]);

        return false;
    }
}
