<?php

declare(strict_types=1);

namespace Modules\Developer\Services;

use InvalidArgumentException;

class ComplianceReport
{
    public static function finding(string $rule, string $category, string $severity, string $module, string $file, string $reason): array
    {
        return [
            'rule_id' => $rule,
            'category' => $category,
            'severity' => $severity,
            'module' => $module,
            'file' => $file,
            'reason' => $reason,
            'fingerprint' => hash('sha256', $rule . ':' . $module . ':' . $file . ':' . $reason),
            'owner' => $module,
            'status' => 'open',
        ];
    }

    public function summarize(array $report): array
    {
        $now = $report['generated_at'];
        $report['findings'] = array_values(array_reduce($report['findings'], function (array $items, array $finding) use ($report, $now): array {
            $items[$finding['fingerprint']] = [
                ...$finding,
                'first_seen_at' => $now,
                'last_seen_at' => $now,
                'release' => $report['source_hash'],
                'evidence' => $finding['file'],
                'next_action' => 'Correct the owning source or provide the required current evidence; do not infer acceptance from static checks.',
            ];

            return $items;
        }, []));
        $blocking = 0;
        $severityCounts = array_fill_keys(['INFO', 'IMPROVEMENT', 'WARNING', 'ERROR', 'CRITICAL'], 0);

        foreach ($report['findings'] as $finding) {
            $severityCounts[$finding['severity']]++;

            if (in_array($finding['severity'], ['ERROR', 'CRITICAL'], true)) {
                $blocking++;
            }
        }

        foreach ($report['categories'] as $category => &$data) {
            $findings = array_values(array_filter($report['findings'], fn (array $item): bool => $item['category'] === $category));
            $data['finding_count'] = count($findings);
            $data['blocking_count'] = count(array_filter($findings, fn (array $item): bool => in_array($item['severity'], ['ERROR', 'CRITICAL'], true)));
            $data['checked_at'] = $now;

            if ($data['blocking_count'] > 0) {
                $data['analysis_status'] = $data['status'];
                $data['status'] = $data['status'] === 'unknown' ? 'unknown' : 'failed';
            }
        }
        unset($data);
        $report['blocking_count'] = $blocking;
        $report['severity_counts'] = $severityCounts;
        $report['category_status_counts'] = array_count_values(array_column($report['categories'], 'status'));
        $report['verdict'] = $blocking === 0 && ! array_intersect(['unknown', 'failed'], array_column($report['categories'], 'status')) ? 'ready_for_acceptance' : 'incomplete';
        $report['severity_policy'] = [
            'CRITICAL' => 'Proven critical boundary/integrity violation; cannot be excepted.',
            'ERROR' => 'Required source convention or missing/failed evidence; blocks release.',
            'WARNING' => 'Requires owner review; cannot establish runtime acceptance.',
            'IMPROVEMENT' => 'Nonblocking improvement only.',
            'INFO' => 'Informational only.',
        ];

        return $report;
    }

    public function compare(array $report, array $baseline): array
    {
        if (! is_array($baseline['findings'] ?? null) || ! is_string($baseline['source_hash'] ?? null) || ! preg_match('/^[a-f0-9]{64}$/D', $baseline['source_hash'])) {
            throw new InvalidArgumentException('Baseline must contain a source hash and findings list.');
        }
        $previous = array_column($baseline['findings'], 'fingerprint');
        $current = array_column($report['findings'], 'fingerprint');

        return [
            'baseline_source_hash' => $baseline['source_hash'],
            'added' => array_values(array_diff($current, $previous)),
            'removed' => array_values(array_diff($previous, $current)),
            'retained' => count(array_intersect($current, $previous)),
            'basis' => 'Fingerprint comparison only; disappearance is not accepted runtime resolution.',
        ];
    }
}
