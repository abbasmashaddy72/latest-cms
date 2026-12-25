<?php

declare(strict_types=1);

namespace Modules\Developer\Services;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Str;
use PHPUnit\Runner\Version;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

readonly class NativeAcceptanceRunner
{
    public function __construct(private SourceIdentity $identity, private NativeAcceptanceReceipt $receipt, private Filesystem $files) {}

    public function run(bool $workers = false): array
    {
        if (! app()->environment('testing') || tenancy()->initialized || is_file(base_path('bootstrap/cache/config.php'))) {
            throw new RuntimeException('Native acceptance requires an uncached central testing configuration.');
        }

        $root = storage_path('generated/evidence/acceptance');
        $this->files->ensureDirectoryExists($root);

        if (is_link($root) || realpath($root) !== realpath(storage_path('generated/evidence')) . '/acceptance') {
            throw new RuntimeException('Native evidence directory must remain inside the project.');
        }

        $relative = 'storage/generated/evidence/acceptance/' . ($workers ? 'workers-' : 'native-') . now()->format('Ymd-His') . '-' . Str::uuid();
        $directory = base_path($relative);
        $this->files->makeDirectory($directory, 0755);
        $sourceHash = $this->identity->hash();
        $arguments = [
            PHP_BINARY,
            'vendor/bin/phpunit',
            ...($workers ? ['-c', 'phpunit.native.xml'] : []),
            '--no-progress',
            '--do-not-cache-result',
            '--log-junit',
            $relative . '/junit.xml',
            '--log-events-text',
            $relative . '/events.txt',
        ];
        $process = new Process($arguments, base_path(), ['APP_ENV' => 'testing', 'COMPOSER_ALLOW_SUPERUSER' => '1']);
        $process->setTimeout(1200);
        $executionFailure = null;

        try {
            $process->run();
        } catch (Throwable $exception) {
            $executionFailure = $exception::class;
        }
        $output = $process->getOutput() . $process->getErrorOutput();
        $this->files->put($directory . '/console.txt', substr($output, 0, 4 * 1024 * 1024));

        if ($executionFailure !== null || strlen($output) > 4 * 1024 * 1024 || ! is_file($directory . '/junit.xml') || filesize($directory . '/junit.xml') === 0) {
            $this->writeJson($directory . '/runner-failure.json', [
                'source_hash' => $sourceHash,
                'generated_at' => now()->toIso8601String(),
                'exit_code' => $process->getExitCode(),
                'execution_failure' => $executionFailure,
                'console_truncated' => strlen($output) > 4 * 1024 * 1024,
                'reason' => 'Execution did not produce complete bounded JUnit; no acceptance is claimed.',
            ]);

            throw new RuntimeException('Native execution failed; inspect ' . $relative . '/runner-failure.json and raw events.');
        }

        $summary = $this->receipt->summarize($this->files->get($directory . '/junit.xml'), $process->getExitCode() ?? 1, $sourceHash, $this->identity->hash());
        $command = 'php vendor/bin/phpunit ' . ($workers ? '-c phpunit.native.xml ' : '') . '--no-progress --do-not-cache-result --log-junit ' . $relative . '/junit.xml';
        $artifact = [
            'schema_version' => 1,
            'producer' => 'insure360-acceptance-runner.v1',
            'source_hash' => $sourceHash,
            'generated_at' => now()->toIso8601String(),
            'scope' => $workers
                ? 'Opt-in private MariaDB/Redis CLI worker suite. Deployed fleet, PostgreSQL, browser and external provider acceptance are excluded.'
                : 'Complete configured default PHPUnit suite; SQLite and fake outbound providers. Browser, production drivers and external services are excluded.',
            'runtime' => ['php' => PHP_VERSION, 'phpunit' => Version::id()],
            'raw_artifacts' => array_map(fn (string $name): array => ['path' => $relative . '/' . $name, 'sha256' => hash_file('sha256', $directory . '/' . $name)], ['junit.xml', 'console.txt', 'events.txt']),
            'summary' => $summary,
            'checks' => array_map(fn (string $id): array => [
                'id' => $id,
                'status' => $summary['status'],
                'command' => $command,
                'assertions' => $summary['assertions'],
            ], $workers
                ? ['tenancy.switching', 'tenancy.worker_isolation', 'tenancy.module_disable']
                : ['acceptance.full_suite']),
        ];
        $this->writeJson($directory . '/receipt.json', $artifact);
        $manifest = [
            'schema_version' => 1,
            'source_hash' => $sourceHash,
            'artifacts' => [['path' => $relative . '/receipt.json', 'sha256' => hash_file('sha256', $directory . '/receipt.json')]],
        ];
        $this->writeJson($directory . '/manifest.json', $manifest);

        return [
            'manifest' => $relative . '/manifest.json',
            'receipt' => $relative . '/receipt.json',
            'summary' => $summary,
        ];
    }

    private function writeJson(string $path, array $value): void
    {
        if ($this->files->put($path, json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . PHP_EOL, true) === false) {
            throw new RuntimeException('Native evidence could not be saved.');
        }
    }
}
