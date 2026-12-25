<?php

declare(strict_types=1);

namespace Modules\Developer\Services;

class DeploymentReadiness
{
    public const CHECKS = [
        'composer',
        'syntax',
        'static_analysis',
        'module_graph',
        'architecture',
        'migrations',
        'environment',
        'frontend',
        'owner_consumer_tests',
        'tenant_isolation',
        'browser_visual',
        'production_services',
        'recovery_rollback',
        'worker_restart',
    ];

    public function plan(string $sourceHash): array
    {
        return [
            'schema_version' => 1,
            'source_hash' => $sourceHash,
            'required_checks' => self::CHECKS,
            'verdict' => 'blocked',
            'reason' => 'No current source-matched release evidence evaluated.',
            'side_effects' => 'none; does not deploy, migrate, restart or send messages',
        ];
    }

    /** Evidence is operator-supplied; this validator does not execute the claimed checks. */
    public function evaluate(array $manifest, string $sourceHash, int $now, int $maxAgeSeconds = 86400): array
    {
        $failures = [];

        if (($manifest['schema_version'] ?? null) !== 1 || ! is_string($manifest['source_hash'] ?? null) || ! hash_equals($sourceHash, $manifest['source_hash'])) {
            $failures[] = 'manifest_source_mismatch';
        }
        $checks = $manifest['checks'] ?? [];

        foreach (self::CHECKS as $name) {
            $check = is_array($checks) && is_array($checks[$name] ?? null) ? $checks[$name] : [];
            $timestamp = isset($check['verified_at']) && is_string($check['verified_at']) ? strtotime($check['verified_at']) : false;
            $valid = ($check['status'] ?? '') === 'passed'
                && is_string($check['source_hash'] ?? null) && hash_equals($sourceHash, $check['source_hash'])
                && $timestamp !== false && $timestamp <= $now && $timestamp >= $now - max(60, $maxAgeSeconds)
                && is_string($check['evidence'] ?? null) && trim($check['evidence']) !== ''
                && is_string($check['command'] ?? null) && trim($check['command']) !== '';
            $valid = $valid && is_string($check['evidence_sha256'] ?? null) && preg_match('/^[a-f0-9]{64}$/D', $check['evidence_sha256']) === 1;

            if ($name === 'architecture' && (($check['verdict'] ?? '') !== 'ready_for_acceptance' || ($check['blocking_findings'] ?? null) !== 0)) {
                $valid = false;
            }

            if (! $valid) {
                $failures[] = $name;
            }
        }

        return [
            'schema_version' => 1,
            'source_hash' => $sourceHash,
            'evaluated_at' => gmdate(DATE_ATOM, $now),
            'verdict' => $failures === [] ? 'evidence_valid' : 'blocked',
            'failed_or_missing' => $failures,
            'basis' => 'Validated operator evidence assertions; independent checks and release approval remain required.',
            'side_effects' => 'none',
        ];
    }
}
