<?php

declare(strict_types=1);

return [
    'auto_analyze' => env('DEVELOPER_AUTO_ANALYZE', false),
    'issue_email' => [
        'enabled' => env('DEVELOPER_ISSUE_EMAIL_ENABLED', false),
        'to' => env('DEVELOPER_EMAIL'),
        'cc' => array_values(array_filter(array_map('trim', explode(',', (string) env('DEVELOPER_EMAIL_CC', ''))))),
        'mailer' => env('DEVELOPER_ISSUE_MAILER'),
    ],
    'runtime_diagnostics_allowed' => false,
    'alert_cooldown_minutes' => 60,
    'alerts' => [
        'enabled' => env('DEVELOPER_ALERTS_ENABLED', false),
        'recipient_ids' => array_values(array_filter(array_map('intval', explode(',', (string) env('DEVELOPER_ALERT_RECIPIENT_IDS', ''))))),
        'escalation_recipient_ids' => array_values(array_filter(array_map('intval', explode(',', (string) env('DEVELOPER_ESCALATION_RECIPIENT_IDS', ''))))),
    ],
    'compliance_evidence_max_age_hours' => 24,
];
