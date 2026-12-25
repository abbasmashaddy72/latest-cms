<?php

declare(strict_types=1);

namespace Modules\Developer\Services;

use Modules\AI\Contracts\IssueAnalyzer;
use Modules\AI\Services\AI\AiFailure;
use Modules\AI\Services\Monitoring\Configuration;
use Modules\Tenant\Services\ModuleManager;

/**
 * Central diagnostic-AI preflight. Never expose provider keys or user evidence.
 * The returned code is safe for storage in issue_analysis_requests.failure_code.
 */
class IssueAnalysisAvailability
{
    /**
     * Pure decision table keeps the preflight testable without a provider or database.
     * Stored codes must fit issue_analysis_requests.failure_code (80 chars).
     */
    public static function firstFailure(array $checks): ?string
    {
        foreach ([
            'diagnostics_enabled' => 'diagnostics_disabled',
            'developer_available' => 'developer_module_unavailable',
            'ai_available' => 'ai_module_unavailable',
            'analyzer_bound' => 'issue_analyzer_unbound',
            'model_configured' => 'diagnostic_model_missing',
            'key_configured' => 'diagnostic_api_key_missing',
            'automatic_enabled' => 'automatic_analysis_disabled',
        ] as $key => $code) {
            if (($checks[$key] ?? false) !== true) {
                return $code;
            }
        }

        return null;
    }

    public static function description(?string $code): string
    {
        if ($code === null) {
            return __('developer::labels.issue.analysis_ready');
        }

        $messages = [
            'diagnostics_disabled' => 'diagnostics_disabled',
            'developer_module_unavailable' => 'developer_module_unavailable',
            'ai_module_unavailable' => 'ai_module_unavailable',
            'issue_analyzer_unbound' => 'issue_analyzer_unbound',
            'diagnostic_model_missing' => 'diagnostic_model_missing',
            'diagnostic_api_key_missing' => 'diagnostic_api_key_missing',
            'automatic_analysis_disabled' => 'automatic_analysis_disabled',
            'analysis_disabled_or_unavailable' => 'analysis_disabled_or_unavailable',
            'queue_unavailable' => 'queue_unavailable',
            'analysis_failed' => 'analysis_failed',
            'operator_unavailable' => 'operator_unavailable',
            'operator_authority_changed' => 'operator_authority_changed',
            'authority_or_configuration_changed' => 'authority_or_configuration_changed',
            'retries_exhausted' => 'retries_exhausted',
        ];

        return isset($messages[$code])
            ? __('developer::messages.issue.analysis_failures.' . $messages[$code])
            : __('developer::messages.issue.analysis_unknown_failure');
    }

    public function checks(bool $automatic = false): array
    {
        $modules = app(ModuleManager::class);

        return [
            'diagnostics_enabled' => app(Configuration::class)->diagnosticsEnabled(),
            'developer_available' => $modules->isAvailable('developer'),
            'ai_available' => $modules->isAvailable('ai'),
            'analyzer_bound' => app()->bound(IssueAnalyzer::class),
            'model_configured' => $this->model() !== '',
            'key_configured' => app(Configuration::class)->key() !== '',
            'automatic_enabled' => ! $automatic || config('developer.auto_analyze', false) === true,
        ];
    }

    public function model(): string
    {
        try {
            return app(Configuration::class)->model('developer.issue_diagnosis');
        } catch (AiFailure) {
            return '';
        }
    }

    public function failureCode(bool $automatic = false): ?string
    {
        return self::firstFailure($this->checks($automatic));
    }

    public function available(bool $automatic = false): bool
    {
        return $this->failureCode($automatic) === null;
    }
}
