<?php

declare(strict_types=1);

namespace Modules\Developer\Services;

use InvalidArgumentException;

class RequirementCoverage
{
    public function inspect(array $matrix, string $sourceHash, ?string $root = null): array
    {
        $root ??= base_path();
        $rows = $matrix['requirements'] ?? [];

        if (! is_array($rows) || ! array_is_list($rows) || count($rows) > 2000) {
            throw new InvalidArgumentException('Requirement coverage must be a bounded list.');
        }
        $findings = [];
        $ids = [];
        $keys = [];
        $statuses = [];
        $phases = [];
        $currentVerified = 0;
        $add = function (string $id, string $reason) use (&$findings): void {
            $findings[] = ComplianceReport::finding('AC-COVERAGE-' . $id, 'requirement_coverage', 'ERROR', 'application', 'docs/execution/requirements.json', $reason);
        };

        foreach ($rows as $row) {
            if (! is_array($row) || ! is_string($row['id'] ?? null) || ! is_string($row['key'] ?? null)) {
                $add('SCHEMA', 'A requirement has no stable ID/key.');

                continue;
            }
            $id = $row['id'];
            $ids[$id] = true;

            if (isset($keys[$row['key']])) {
                $add($id, 'Duplicate stable requirement key.');
            }
            $keys[$row['key']] = true;
            $status = $row['status'] ?? 'UNKNOWN';
            $statuses[$status] = ($statuses[$status] ?? 0) + 1;
            $phase = $row['active_phase'] ?? 'NONE';
            $phases[$phase][$status] = ($phases[$phase][$status] ?? 0) + 1;

            if (! in_array($status, ['VERIFIED', 'ALREADY COMPLIANT', 'BLOCKED', 'IN PROGRESS', 'NOT STARTED', 'NOT APPLICABLE', 'SUPERSEDED'], true)) {
                $add($id, 'Unknown requirement status.');
            }

            if (! is_string($row['owner'] ?? null) || trim($row['owner']) === '') {
                $add($id, 'Requirement has no accountable owner.');
            }
            $path = $this->path($root, $row['source'] ?? '');
            $text = $path ? file_get_contents($path) : '';

            if (! preg_match('/^#{2,4}\s+' . preg_quote($id, '/') . '\.\s+.+$/m', $text)) {
                $add($id, 'Requirement has no resolvable full-text authoritative owner; a coverage-list row alone is insufficient.');
            }

            if (preg_match('/PHASE_(\d+)_/', (string) ($row['source'] ?? ''), $ownerPhase) && $phase !== $ownerPhase[1]) {
                $add($id, 'Active phase differs from the current full-text authority owner.');
            }

            if (in_array($status, ['VERIFIED', 'ALREADY COMPLIANT'], true)) {
                $evidence = $this->path($root, $row['evidence_path'] ?? '');

                if (($row['source_hash'] ?? null) !== $sourceHash || ! $evidence || ! (bool) ($row['verification'] ?? null)) {
                    $add($id, 'Claimed verification lacks current source-matched command/test evidence; historical verification remains historical.');
                } else {
                    $currentVerified++;
                }
            }

            if ($status === 'NOT APPLICABLE' && (! (bool) ($row['applicability'] ?? null) || ! (bool) ($row['result'] ?? null) || ! (bool) ($row['evidence_path'] ?? null) && ! (bool) ($row['files'] ?? null))) {
                $add($id, 'Not-applicable status needs an explicit evidence-backed reason.');
            }

            if ($status === 'SUPERSEDED' && ! (bool) ($row['replacement'] ?? null)) {
                $add($id, 'Superseded requirement must name its current replacement.');
            }
        }

        foreach ([
            ...array_map(fn (int $n): string => sprintf('R-%03d', $n), range(1, 200)),
            ...array_map(fn (int $n): string => sprintf('B-%03d', $n), range(1, 148)),
        ] as $id) {
            if (! isset($ids[$id])) {
                $add($id, 'Original requirement ID vanished from the coverage matrix.');
            }
        }

        $evidenceFiles = glob($root . '/docs/execution/authority/*.md');

        foreach (($evidenceFiles ? $evidenceFiles : []) as $path) {
            if (! preg_match('/(?:COMMON_EXECUTION_RULES|PHASE_\d+)/', basename($path))) {
                continue;
            }
            preg_match_all('/^#{2,4}\s+((?:R|B|C|P\d+|U\d+|AC)-\d+[A-Z]?)\.\s+/m', file_get_contents($path), $matches);

            foreach ($matches[1] as $id) {
                if (! isset($ids[$id])) {
                    $add($id, 'Full-text authoritative requirement is absent from the matrix.');
                }
            }
        }

        foreach ($phases as $phase => $phaseStatuses) {
            $unfinished = array_intersect_key($phaseStatuses, array_flip(['IN PROGRESS', 'BLOCKED', 'NOT STARTED', 'UNKNOWN']));

            if (array_sum($unfinished) > 0) {
                $add('INCOMPLETE-' . $phase, 'Phase ' . $phase . ' has ' . array_sum($unfinished) . ' unfinished/blocked requirements; applicable incomplete work prevents final compliance.');
            }
        }

        return [
            'row_count' => count($rows),
            'original_r_count' => count(array_filter(array_keys($ids), fn (string $id): bool => str_starts_with($id, 'R-'))),
            'original_b_count' => count(array_filter(array_keys($ids), fn (string $id): bool => str_starts_with($id, 'B-'))),
            'status_counts' => $statuses,
            'phase_status_counts' => $phases,
            'current_verified_count' => $currentVerified,
            'findings' => $findings,
            'basis' => 'Executable traceability/freshness checks; matrix labels do not prove implementation or acceptance.',
        ];
    }

    private function path(string $root, mixed $relative): ?string
    {
        if (! is_string($relative) || $relative === '') {
            return null;
        }
        $path = realpath($root . '/' . $relative);
        $realRoot = realpath($root);

        return $realRoot && $path && is_file($path) && str_starts_with($path, $realRoot . DIRECTORY_SEPARATOR) && filesize($path) <= 8 * 1024 * 1024 ? $path : null;
    }
}
