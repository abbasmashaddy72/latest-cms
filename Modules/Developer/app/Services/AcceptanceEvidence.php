<?php

declare(strict_types=1);

namespace Modules\Developer\Services;

use Carbon\CarbonImmutable;
use RuntimeException;
use Throwable;

class AcceptanceEvidence
{
    public const REQUIRED = [
        'module_contracts' => ['modules.surface_registry', 'modules.disabled_consumers'],
        'dependency_graph' => ['modules.coexistence'],
        'ownership' => ['contracts.consumer_identity'],
        'composer' => ['packages.clean_install'],
        'root_composition' => ['composition.optional_consumers'],
        'tenancy' => ['tenancy.switching', 'tenancy.worker_isolation', 'tenancy.module_disable'],
        'authorization' => ['authorization.guards', 'authorization.direct_denial', 'authorization.revocation', 'authorization.inspector'],
        'cms_parity' => [
            'cms.baseline_parity',
            'cms.media_isolation',
            'cms.responsive_accessibility',
            'cms.publishing',
            'cms.glass_solid_smart_images',
        ],
        'notifications_payments' => ['comms.participants', 'comms.retry', 'comms.report_totals', 'payment.replay', 'payment.concurrency'],
        'widgets' => ['widgets.registry', 'widgets.injection', 'widgets.revocation'],
        'performance' => ['performance.profiles', 'performance.starvation', 'performance.capacity'],
        'failures' => ['diagnostics.producers', 'diagnostics.fail_safe', 'diagnostics.redaction'],
        'laravel_upgrade' => ['upgrade.laravel'],
        'filament_upgrade' => ['upgrade.filament'],
        'lob_duplication' => ['insurance.combined_consumers'],
        'packages' => ['packages.compatibility'],
        'documentation' => ['docs.audiences', 'docs.search_cache', 'docs.rendering'],
        'configuration' => ['configuration.cache_context', 'configuration.diagnostics_audit'],
        'requirement_coverage' => ['acceptance.requirement_matrix', 'acceptance.omission_review'],
        'test_evidence' => ['acceptance.full_suite', 'checkers.bad_good'],
    ];

    public function read(?string $manifestPath, string $sourceHash): array
    {
        $checks = [];
        $problems = [];

        if ($manifestPath === null || trim($manifestPath) === '') {
            return $this->discover($sourceHash);
        }

        try {
            $path = $this->path($manifestPath);
            $manifest = json_decode(file_get_contents($path), true, 32, JSON_THROW_ON_ERROR);

            if (! is_array($manifest) || ($manifest['schema_version'] ?? null) !== 1 || ($manifest['source_hash'] ?? null) !== $sourceHash || ! is_array($manifest['artifacts'] ?? null) || ! array_is_list($manifest['artifacts']) || count($manifest['artifacts']) < 1 || count($manifest['artifacts']) > 100) {
                throw new RuntimeException('Evidence manifest version/source does not match current source.');
            }

            $paths = [];

            foreach ($manifest['artifacts'] as $artifact) {
                if (! is_array($artifact) || ! is_string($artifact['path'] ?? null) || ! is_string($artifact['sha256'] ?? null) || ! preg_match('/^[a-f0-9]{64}$/D', $artifact['sha256'])) {
                    throw new RuntimeException('Evidence contains an invalid artifact descriptor.');
                }
                $path = $this->path($artifact['path']);

                if (isset($paths[$path])) {
                    throw new RuntimeException('Evidence repeats an artifact path.');
                }
                $paths[$path] = true;

                if (! hash_equals(hash_file('sha256', $path), (string) ($artifact['sha256']))) {
                    throw new RuntimeException('Evidence artifact digest mismatch.');
                }
                $data = json_decode(file_get_contents($path), true, 32, JSON_THROW_ON_ERROR);
                $fresh = is_array($data) && is_string($data['generated_at'] ?? null) && CarbonImmutable::parse($data['generated_at'])->between(now()->subHours(max(1, min(168, (int) config('developer.compliance_evidence_max_age_hours', 24)))), now());

                if (! is_array($data) || ($data['schema_version'] ?? null) !== 1 || ($data['source_hash'] ?? null) !== $sourceHash || ! $fresh || ($data['producer'] ?? null) !== 'insure360-acceptance-runner.v1' || ! is_array($data['checks'] ?? null) || ! array_is_list($data['checks']) || count($data['checks']) < 1 || count($data['checks']) > 100) {
                    throw new RuntimeException('Evidence artifact is stale or belongs to a different source/producer.');
                }
                $artifactChecks = [];

                foreach ($data['checks'] as $check) {
                    if (! is_array($check) || ! is_string($check['id'] ?? null)) {
                        throw new RuntimeException('Evidence check must be a structured registered check.');
                    }
                    $id = $check['id'];
                    $known = in_array($id, array_merge(...array_values(self::REQUIRED)), true);
                    $valid = $known && in_array($check['status'] ?? null, ['passed', 'failed', 'blocked'], true) && is_string($check['command'] ?? null) && trim($check['command']) !== '' && strlen($check['command']) <= 2000 && is_int($check['assertions'] ?? null) && $check['assertions'] > 0;

                    if (! $valid || isset($checks[$id]) || isset($artifactChecks[$id])) {
                        throw new RuntimeException('Evidence contains an invalid or repeated check.');
                    }
                    $artifactChecks[$id] = [
                        ...$check,
                        'artifact' => $artifact['path'],
                        'sha256' => $artifact['sha256'],
                        'generated_at' => $data['generated_at'],
                    ];
                }
                $checks = [...$checks, ...$artifactChecks];
            }
        } catch (Throwable $exception) {
            $problems[] = $exception->getMessage();
            $checks = [];
        }

        return [
            'checks' => $checks,
            'problems' => $problems,
            'manifests' => $problems === [] ? [$manifestPath] : [],
            'notice' => $problems === [] ? null : 'The supplied acceptance manifest could not be verified.',
        ];
    }

    /**
     * Read only source-matched, bounded runner manifests; never infer passed tests
     * from a successful static scan or from an unverified file name.
     *
     * Receipts from different native suites are merged. If a check was executed
     * multiple times, the newest verifiable result wins, including failed results.
     */
    private function discover(string $sourceHash): array
    {
        $root = storage_path('generated/evidence/acceptance');

        if (! is_dir($root) || is_link($root)) {
            return [
                'checks' => [],
                'problems' => [],
                'manifests' => [],
                'notice' => 'No acceptance evidence found. Run the applicable acceptance suites, then request another source scan.',
            ];
        }

        $candidates = glob($root . '/*/manifest.json') ?: [];
        usort($candidates, static fn (string $a, string $b): int => (filemtime($b) ?: 0) <=> (filemtime($a) ?: 0));
        $checks = [];
        $problems = [];
        $manifests = [];
        $examined = 0;

        foreach ($candidates as $candidate) {
            // Bounded discovery: evidence is not a source of executable instructions.
            if (++$examined > 200) {
                break;
            }

            if (is_link($candidate) || ! is_file($candidate) || filesize($candidate) > 1048576) {
                continue;
            }

            $data = json_decode((string) file_get_contents($candidate), true);

            if (! is_array($data) || ($data['source_hash'] ?? null) !== $sourceHash) {
                continue;
            }

            $relative = 'storage/generated/evidence/acceptance/' . basename(dirname($candidate)) . '/manifest.json';
            $result = $this->read($relative, $sourceHash);

            if ($result['problems'] !== []) {
                $problems[] = $relative . ': ' . implode('; ', $result['problems']);

                continue;
            }

            $manifests[] = $relative;

            foreach ($result['checks'] as $id => $check) {
                $previous = $checks[$id] ?? null;

                if ($previous === null || strcmp($check['generated_at'], $previous['generated_at']) > 0) {
                    $checks[$id] = $check;
                }
            }
        }

        return [
            'checks' => $checks,
            'problems' => $problems,
            'manifests' => $manifests,
            'notice' => $manifests === []
                ? 'No current source-matched acceptance manifest found. Existing scans cannot certify tests; run acceptance checks for this source and rescan.'
                : count($manifests) . ' verified acceptance manifest(s) attached to this source scan.',
        ];
    }

    private function path(string $relative): string
    {
        $path = realpath(str_starts_with($relative, 'storage/generated/evidence/acceptance/')
            ? storage_path(substr($relative, strlen('storage/')))
            : base_path($relative));
        $root = realpath(storage_path('generated/evidence/acceptance'));
        $fixtureRoot = app()->runningUnitTests()
            ? realpath(base_path('storage/test-reports/developer/acceptance'))
            : false;
        $permitted = $path && (($root && str_starts_with($path, $root . DIRECTORY_SEPARATOR))
            || ($fixtureRoot && str_starts_with($path, $fixtureRoot . DIRECTORY_SEPARATOR)));

        if (! $permitted || ! is_file($path) || filesize($path) > 4 * 1024 * 1024) {
            throw new RuntimeException('Evidence must be a bounded file under storage/generated/evidence/acceptance.');
        }

        return $path;
    }
}
