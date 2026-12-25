<?php

declare(strict_types=1);

return [
    'analysis_helper_text' => 'Choose an unreviewed diagnosis for this issue. This action never applies source changes.',
    'commit_helper_text' => 'A Git commit, deployment change, or an independently traceable reference.',
    'expires_helper_text' => 'Required and limited to 90 days for exceptions. Critical findings cannot be excepted. Resolution needs a current clean category scan; stored exceptions never suppress required release checks.',
    'helper_texts' => [
        'analyses' => 'All suggestions remain unverified until separately tested. Disposition does not apply code.',
        'recent_occurrences' => 'Latest retained occurrences; aggregate occurrence count includes older events.',
    ],
    'issue' => [
        'analysis_blocked' => 'Analysis is waiting for enabled AI diagnostics, a configured provider, and an available AI module.',
        'analysis_failures' => [
            'ai_module_unavailable' => 'AI module is not available in the central context. Check module availability.',
            'analysis_disabled_or_unavailable' => 'Analysis was blocked by an earlier configuration check. Recheck readiness and retry.',
            'analysis_failed' => 'Analysis failed during execution. Check the sanitized operational logs.',
            'authority_or_configuration_changed' => 'Permissions or AI availability changed before the result could be saved.',
            'automatic_analysis_disabled' => 'Automatic issue analysis is disabled. Manual analysis is still allowed when configured.',
            'developer_module_unavailable' => 'Developer module is not available in the central context.',
            'diagnostic_api_key_missing' => 'OpenRouter credentials are not configured. Set OPENROUTER_API_KEY.',
            'diagnostic_model_missing' => 'No diagnostic model is configured. Set AI_ISSUE_ANALYSIS_MODEL or the OpenRouter policy model.',
            'diagnostics_disabled' => 'Diagnostic AI is disabled. Enable AI_ISSUE_ANALYSIS_ENABLED in the AI module configuration.',
            'issue_analyzer_unbound' => 'AI issue analyzer is not registered. Check AIServiceProvider.',
            'operator_authority_changed' => 'The requesting operator no longer has permission to analyze issues.',
            'operator_unavailable' => 'The requesting central operator is no longer available.',
            'queue_unavailable' => 'The analysis queue could not accept the request. Check the central_developer connection and AI worker.',
            'retries_exhausted' => 'The analysis job reached its retry limit.',
        ],
        'analysis_queued' => 'Analysis is queued. Refresh the report to see progress and recommendations.',
        'analysis_unknown_failure' => 'Analysis unavailable. Check the diagnostic AI configuration and job logs.',
        'no_analysis' => 'No completed AI proposal is available. Manual investigation remains available.',
    ],
    'peak_memory_helper_text' => 'Replace this assumption with a measured peak before deployment.',
    'reason_helper_text' => 'Explain what was investigated, what changed, and how it can be verified.',
    'scan' => [
        'cli_read_only' => 'This command prints a report; it does not update this page or apply fixes. Use Run a new scan to refresh the saved report.',
    ],
];
