<?php

declare(strict_types=1);

namespace Modules\Developer\Console;

use Illuminate\Console\Command;
use Modules\Base\Contracts\ContextProvider;
use Modules\Base\Contracts\ModuleAccess;
use Modules\Base\Diagnostics\Diagnostics;
use Modules\Developer\Services\ArchitectureAnalyzer;
use Modules\Developer\Services\ComplianceReport;
use Modules\Developer\Services\ComplianceStore;
use Modules\Tenant\Services\TenantContext;
use RuntimeException;
use Throwable;

class ArchitectureCheck extends Command
{
    protected $signature = 'architecture:check {--output= : JSON report path} {--evidence= : Source-matched runner manifest under storage/generated/evidence/acceptance} {--baseline= : Previous bounded report under storage/generated/evidence for fingerprint comparison} {--persist : Store findings with current central operator authority}';

    protected $description = 'Scan executable architecture conventions; fail on blocking or unknown gates.';

    public function handle(ArchitectureAnalyzer $analyzer): int
    {
        try {
            abort_unless(! tenancy()->initialized && app(ModuleAccess::class)->decide('developer', app(ContextProvider::class)->current())->allowed(), 403);
            $evidenceOption = $this->option('evidence');
            $report = $analyzer->run(($evidenceOption ? $evidenceOption : null));

            $baseline = $this->option('baseline');

            if ($baseline) {
                $path = realpath(base_path((string) $baseline));
                $root = realpath(storage_path('generated/evidence'));
                abort_unless($path && $root && is_file($path) && str_starts_with($path, $root . DIRECTORY_SEPARATOR) && filesize($path) <= 8 * 1024 * 1024, 422, 'Baseline must be a bounded report beneath evidence.');
                $report['comparison'] = app(ComplianceReport::class)->compare($report, json_decode(file_get_contents($path), true, 32, JSON_THROW_ON_ERROR));
            }
            $json = json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

            $path = $this->option('output');

            if ($path) {
                $directory = realpath(dirname((string) $path));
                $root = realpath(storage_path('generated/evidence'));
                abort_unless($directory && $root && ($directory === $root || str_starts_with($directory, $root . DIRECTORY_SEPARATOR)) && ! is_link((string) $path) && str_ends_with((string) $path, '.json'), 422, 'Output must be a JSON file in an existing generated evidence directory.');

                if (file_put_contents($path, $json . PHP_EOL, LOCK_EX) === false) {
                    throw new RuntimeException('Report write failed.');
                }
            } else {
                $this->line($json);
            }

            if ($this->option('persist')) {
                abort_unless(app(TenantContext::class)->id() === null, 403);
                app(ComplianceStore::class)->save($report);
            }
            $this->line($report['blocking_count'] . ' blocking findings; verdict ' . $report['verdict'] . '.');

            return $report['verdict'] === 'ready_for_acceptance' ? self::SUCCESS : self::FAILURE;
        } catch (Throwable $exception) {
            Diagnostics::failure('developer', 'developer.console.failed', $exception);
            $this->error('Operation failed. Review the sanitized application incident log.');

            return self::FAILURE;
        }
    }
}
