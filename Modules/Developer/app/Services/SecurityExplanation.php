<?php

declare(strict_types=1);

namespace Modules\Developer\Services;

use LogicException;
use Modules\AI\Contracts\SecurityFindingAnalyzer;
use Modules\AI\Services\Monitoring\Configuration;
use Modules\Base\Contracts\ActorAuthorizer;
use Modules\Base\Contracts\ContextProvider;
use Modules\Base\Contracts\ModuleAccess;
use Modules\Base\Diagnostics\Redactor;
use Modules\Security\Contracts\FindingSource;

class SecurityExplanation
{
    public function explain(int $id): array
    {
        abort_unless(app(ModuleAccess::class)->decide('developer', app(ContextProvider::class)->current())->allowed(), 403);

        return app(FindingSource::class)->explain($id);
    }

    public function analyze(int $id): array
    {
        abort_unless(app(ActorAuthorizer::class)->allows('analyze_security_findings', app(ContextProvider::class)->current()), 403);
        $finding = $this->explain($id);

        if (! app(Configuration::class)->diagnosticsEnabled() || app(ContextProvider::class)->current()->tenantId !== null || ! app()->bound(SecurityFindingAnalyzer::class) || ! app(ModuleAccess::class)->decide('ai', app(ContextProvider::class)->current())
            ->allowed()) {
            return [
                'status' => 'unavailable',
                'reason' => 'An available AI module and provider have not been configured. The guarded explanation and manual verification remain available.',
            ];
        }
        $analysis = app(SecurityFindingAnalyzer::class)->analyze(app(Redactor::class)->redact($finding));

        $this->validateAnalysis($analysis);
        $safe = app(Redactor::class)->redact($analysis);
        app(FindingSource::class)->rememberAnalysis($id, $safe);

        return [
            'status' => 'review_required',
            ...$safe,
        ];
    }

    private function validateAnalysis(array $analysis): void
    {
        foreach ([
            'recommended_solution',
            'confidence',
            'affected_modules',
            'affected_files',
            'verification_steps',
        ] as $key) {
            if (! isset($analysis[$key]) || ! is_string($analysis[$key]) && ! is_array($analysis[$key])) {
                throw new LogicException('Malformed provider analysis.');
            }
        }
    }
}
