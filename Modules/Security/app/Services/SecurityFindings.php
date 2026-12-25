<?php

declare(strict_types=1);

namespace Modules\Security\Services;

use Modules\Base\Diagnostics\Redactor;
use Modules\Security\Contracts\FindingSource;

class SecurityFindings implements FindingSource
{
    public function explain(int $findingId): array
    {
        $event = app(SecurityAccess::class)->event($findingId, 'view_security_findings');
        $history = app(SecurityAccess::class)
            ->query('view_security_findings')
            ->where('subject_type', 'security.finding')
            ->where('subject_key', (string) $findingId)
            ->where('event_type', 'remediation.reviewed')
            ->get([
                'created_at',
                'properties',
            ])->toArray();

        return [
            'id' => $event->id,
            'issue' => $event->event_type,
            'severity' => $event->severity,
            'recommended_solution' => 'Review the actor capability, tenant boundary, record scope and corresponding protected operation. Reproduce in a disposable environment before making a reviewed change.',
            'confidence' => 'rule-based',
            'affected_modules' => ['Security'],
            'affected_files' => ['Modules/Security/app/Services/SecurityRecorder.php'],
            'verification_steps' => [
                'Reproduce the denied operation with an authorized and unauthorized actor.',
                'Run the owning module contract tests.',
                'Review the resulting sanitized audit and grant changes.',
            ],
            'history' => $history,
        ];
    }

    public function rememberAnalysis(int $findingId, array $analysis): void
    {
        app(SecurityAccess::class)->event($findingId, 'analyze_security_findings');
        app(SecurityRecorder::class)->record(
            'remediation.reviewed',
            ['analysis' => app(Redactor::class)->redact($analysis)],
            subjectType: 'security.finding',
            subjectKey: (string) $findingId
        );
    }
}
