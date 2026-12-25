<?php

declare(strict_types=1);

namespace Modules\Developer\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Base\Diagnostics\DiagnosticPolicy;
use Modules\Base\Diagnostics\Diagnostics;
use Modules\Base\DTOs\ActorContext;
use Modules\Base\DTOs\ExecutionContext;
use Modules\Developer\Diagnostics\DeveloperDiagnosticSink;
use Modules\Developer\Diagnostics\IncidentRecorder;
use Modules\Developer\Diagnostics\RequestMetrics;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

use function Illuminate\Support\defer;

final class MeasureRequest
{
    public function handle(Request $request, Closure $next): Response
    {
        $policy = app(DiagnosticPolicy::class);
        $slow = $policy->enabled('developer', 'performance', 'request.slow') && $policy->accepts('developer', 'performance', 'warning', 'request.slow');
        $repeated = $policy->enabled('developer', 'performance', 'query.repeated') && $policy->accepts('developer', 'performance', 'warning', 'query.repeated');

        if (! app()->bound(IncidentRecorder::class) || ! ($slow || $repeated) || $request->is('_local/error-pages/*')) {
            return $next($request);
        }

        if (! app()->environment('local', 'testing')) {
            $sample = max(0, min(100, (int) config('diagnostics.performance.deployed_sample_percent', 2)));

            if (mt_rand(1, 100) > $sample) {
                return $next($request);
            }
        }

        $start = hrtime(true);
        $metrics = new RequestMetrics(max(1, min(2000, (int) config('diagnostics.performance.query_evidence_limit', 500))));
        $request->attributes->set(RequestMetrics::class, $metrics);
        if ($slow && $request->hasHeader('X-Livewire')) {
            $request->attributes->set('diagnostics_livewire_components', []);
        }
        $response = null;

        try {
            return $response = $next($request);
        } finally {
            $request->attributes->remove(RequestMetrics::class);
            $components = array_keys((array) $request->attributes->get('diagnostics_livewire_components'));
            $request->attributes->remove('diagnostics_livewire_components');
            $duration = (hrtime(true) - $start) / 1000000;

            try {
                $groups = $repeated ? $metrics->repeated(max(2, (int) config('diagnostics.thresholds.repeated_queries', 5))) : [];
                $slow = $slow && ($duration >= config('diagnostics.thresholds.duration_ms', 1000)
                    || $metrics->queries >= config('diagnostics.thresholds.queries', 100)
                    || $metrics->slowestMs >= config('diagnostics.thresholds.slow_query_ms', 1000));

                if ($slow || $groups !== []) {
                    $context = $this->context($request, $metrics);
                    $details = [
                        'route' => $request->route()?->getName(),
                        'route_template' => $request->route()?->uri(),
                        'method' => $request->method(),
                        'status_code' => $response?->getStatusCode(),
                        'duration_ms' => round($duration, 2),
                        'query_count' => $metrics->queries,
                        'query_ms' => round($metrics->queryMs, 2),
                        'slowest_query_ms' => round($metrics->slowestMs, 2),
                        'peak_memory_bytes' => memory_get_peak_usage(true),
                        'livewire' => $request->hasHeader('X-Livewire'),
                        'truncated' => $metrics->truncated,
                    ];

                    $slowestQuery = $metrics->slowestQuery;
                    $component = $slow && $details['route'] === 'livewire.update' ? $this->componentLabel($components) : null;
                    defer(function () use ($slow, $context, $details, $slowestQuery, $groups, $component): void {
                        if ($slow) {
                            $componentEvidence = $component === null ? [] : ['component' => $component];
                            $this->record('request.slow', $context, [
                                ...$details,
                                ...$componentEvidence,
                                'slowest_query' => $slowestQuery,
                            ]);
                        }

                        foreach ($groups as $group) {
                            $this->record('query.repeated', $context, [
                                ...$details,
                                ...$group,
                                'query_ms' => $details['query_ms'],
                                'group_query_ms' => round($group['query_ms'], 2),
                                'truncated' => $details['truncated'] || $group['truncated'],
                            ]);
                        }
                    }, always: true);
                }
            } catch (Throwable) {
                error_log('Request performance capture unavailable.');
            }
        }
    }

    /** @param list<string> $components */
    private function componentLabel(array $components): string
    {
        if ($components === []) {
            return 'before-hydration';
        }

        if (count($components) === 1 && preg_match('/^[A-Za-z0-9_\\\\]{1,191}$/D', $components[0])) {
            return $components[0];
        }

        sort($components, SORT_STRING);

        return 'bundle:' . hash('sha256', implode('|', $components));
    }

    private function context(Request $request, RequestMetrics $metrics): ExecutionContext
    {
        $current = Diagnostics::context();
        $tenantId = $request->attributes->get('diagnostics_tenant_id') ?? $metrics->tenantId ?? $current->tenantId;
        $actor = $request->attributes->get('diagnostics_actor');

        return new ExecutionContext(
            tenantId: $tenantId,
            actor: is_array($actor) && isset($actor['id'], $actor['guard'])
                ? new ActorContext($actor['id'], $actor['guard'])
                : ($current->tenantId === $tenantId ? $current->actor : new ActorContext),
            requestId: $request->attributes->get('request_id') ?? $current->requestId,
            correlationId: $current->correlationId,
            release: $current->release,
            panel: $request->attributes->get('diagnostics_panel') ?? $current->panel,
        );
    }

    private function record(string $event, ExecutionContext $context, array $details): void
    {
        try {
            app(DeveloperDiagnosticSink::class)->write('warning', [
                ...$context->toArray(),
                'module' => 'developer',
                'category' => 'performance',
                'operation' => $event,
                'details' => $details,
            ], $context);
        } catch (Throwable) {
            error_log('Request performance capture unavailable.');
        }
    }
}
