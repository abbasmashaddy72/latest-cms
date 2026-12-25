<?php

declare(strict_types=1);

return [
    'analysis_requested' => [
        'description' => 'Review the saved analysis and verify it before applying a fix.',
        'title' => 'Analysis requested',
    ],
    'expires_at_required_error' => 'Expires at :value_1. Required error and audit policy remains independent.',
    'issue_mail' => [
        'analysis_ready' => [
            'description' => 'An AI diagnosis proposal is ready for review. Verify its recommendations before applying changes.',
            'subject' => 'Insure360 analysis ready for issue #:id',
            'title' => 'Analysis ready for issue #:id',
        ],
        'created' => [
            'description' => 'An operational issue requires investigation. Open the protected report for sanitized evidence.',
            'subject' => 'Insure360 issue #:id recorded',
            'title' => 'Issue #:id recorded',
        ],
        'open_report' => 'Open protected issue report',
        'privacy' => 'Sign in with Developer access to view the report. This email omits tenant data, exception text, and AI evidence.',
    ],
    'old_scans_removed' => ':value_1 old scans removed',
    'prune_diagnostics' => [
        'success' => [
            'description' => 'Deleted :issues issue records and :analyses standalone analyses. Receipt: :operation',
            'title' => 'Diagnostic Retention Completed',
        ],
    ],
    'queued_request_processing_notice' => 'Request #:value_1 will be processed by the long-running queue; current access is rechecked by the worker.',
    'retry_failed_job' => [
        'error' => [
            'title' => 'Unable to dispatch the retry.',
        ],
        'success' => [
            'title' => 'Failed-job retry dispatched to Horizon.',
        ],
        'warning' => [
            'title' => 'A retry for this job was recently requested.',
        ],
    ],
    'scan' => [
        'success' => [
            'title' => 'Architecture scan queued',
        ],
    ],
    'temporary_diagnostics' => [
        'success' => [
            'title' => 'Diagnostic Settings Updated',
        ],
    ],
];
