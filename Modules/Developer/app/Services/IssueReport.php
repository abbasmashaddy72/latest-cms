<?php

declare(strict_types=1);

namespace Modules\Developer\Services;

use Modules\Developer\Models\Issue;

class IssueReport
{
    public function data(Issue $issue): array
    {
        app(DeveloperAccess::class)->authorize();
        $connection = $issue->getConnection();
        $analyses = $connection->table('issue_analyses')
            ->where('developer_issue_id', $issue->id)
            ->latest('id')
            ->limit(10)
            ->get();
        $reports = [];

        foreach ($analyses as $analysis) {
            $suggestion = json_decode((string) $analysis->suggestion, true);
            $reports[] = [
                'id' => $analysis->id,
                'status' => $analysis->status,
                'created_at' => $analysis->created_at,
                'cause' => is_string($suggestion['cause'] ?? null) ? $suggestion['cause'] : '',
                'confidence' => is_numeric($suggestion['confidence'] ?? null) ? round((float) $suggestion['confidence'] * 100) . '%' : null,
                'solution' => array_values(array_filter((array) ($suggestion['solution'] ?? []), 'is_string')),
                'verification' => array_values(array_filter((array) ($suggestion['verification'] ?? []), 'is_string')),
                'risks' => array_values(array_filter((array) ($suggestion['risks'] ?? []), 'is_string')),
                'patches' => array_values(array_filter((array) ($suggestion['patches'] ?? []), static fn ($patch): bool => is_array($patch) && is_string($patch['file'] ?? null) && is_string($patch['diff'] ?? null))),
            ];
        }
        $source = $issue->evidence['details']['source_file'] ?? null;
        $files = is_string($source) && $source !== '[redacted]' ? [$source] : [];

        foreach ((array) ($issue->evidence['details']['trace'] ?? []) as $frame) {
            if (is_array($frame) && is_string($frame['file'] ?? null) && $frame['file'] !== '') {
                $files[] = $frame['file'];
            }
        }

        return [
            'reports' => $reports,
            'files' => array_values(array_unique($files)),
            'requests' => $connection
                ->table('issue_analysis_requests')
                ->where('developer_issue_id', $issue->id)
                ->latest('id')
                ->limit(10)
                ->get(['id', 'origin', 'status', 'attempts', 'failure_code', 'created_at', 'finished_at']),
            'deliveries' => $connection
                ->table('issue_deliveries')
                ->where('developer_issue_id', $issue->id)
                ->latest('id')
                ->limit(10)
                ->get(['event', 'status', 'failure_code', 'sent_at']),
        ];
    }
}
