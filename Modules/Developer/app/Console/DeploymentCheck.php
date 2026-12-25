<?php

declare(strict_types=1);

namespace Modules\Developer\Console;

use Illuminate\Console\Command;
use Modules\Developer\Services\DeploymentReadiness;
use Modules\Developer\Services\SourceIdentity;
use Modules\Tenant\Services\ModuleManager;
use Throwable;

class DeploymentCheck extends Command
{
    protected $signature = 'developer:deployment-check {--manifest= : Local evidence manifest} {--plan : Print the evidence contract only}';

    protected $description = 'Validate source-matched release evidence without executing release operations.';

    public function handle(DeploymentReadiness $readiness, SourceIdentity $identity): int
    {
        try {
            abort_unless(! tenancy()->initialized && app(ModuleManager::class)->isAvailable('developer'), 403);
            $hash = $identity->hash();

            if ($this->option('plan')) {
                abort_if((bool) $this->option('manifest'), 422, 'Plan and manifest are mutually exclusive.');
                $this->line(json_encode($readiness->plan($hash), JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));

                return self::SUCCESS;
            }
            $path = (string) $this->option('manifest');
            abort_unless($path !== '' && is_file($path) && ! is_link($path) && filesize($path) <= 1048576, 422, 'A regular local manifest no larger than 1 MiB is required.');
            $manifest = json_decode(file_get_contents($path), true, 32, JSON_THROW_ON_ERROR);
            abort_unless(is_array($manifest) && ! array_is_list($manifest), 422);
            $evidenceRoot = realpath(storage_path('generated/evidence'));

            foreach ((array) ($manifest['checks'] ?? []) as $check) {
                abort_unless(is_array($check) && is_string($check['evidence'] ?? null) && is_string($check['evidence_sha256'] ?? null), 422);
                $artifact = realpath(base_path($check['evidence']));
                abort_unless($evidenceRoot && $artifact && str_starts_with($artifact, $evidenceRoot . DIRECTORY_SEPARATOR) && is_file($artifact) && filesize($artifact) <= 4194304 && hash_equals($check['evidence_sha256'], hash_file('sha256', $artifact)), 422, 'Evidence artifact is outside the protected evidence tree or its digest changed.');
            }
            $result = $readiness->evaluate($manifest, $hash, time(), max(1, (int) config('developer.compliance_evidence_max_age_hours', 24)) * 3600);
            $this->line(json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));

            return $result['verdict'] === 'evidence_valid' ? self::SUCCESS : self::FAILURE;
        } catch (Throwable) {
            $this->error('Release evidence is invalid or unavailable. No release operation ran.');

            return self::FAILURE;
        }
    }
}
