<?php

declare(strict_types=1);

namespace Modules\Base\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use Modules\Base\Contracts\DiagnosticRecorder;
use Modules\Base\Diagnostics\Diagnostics;
use Modules\Base\Diagnostics\LazyDiagnostics;
use Modules\Base\Diagnostics\LifecycleDiagnostics;
use Modules\Base\DTOs\ActorContext;
use Modules\Base\DTOs\ExecutionContext;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class CaptureRequestIdentifiers
{
    public function handle(Request $request, Closure $next): Response
    {
        Diagnostics::resetConsole();
        $previous = Context::get('request_id');
        $previousCorrelation = Context::get('correlation_id');
        $id = (string) Str::uuid();
        $request->attributes->set('request_id', $id);
        Context::add('request_id', $id);
        Context::add('correlation_id', $id);

        $recorder = app()->resolved(DiagnosticRecorder::class) ? app(DiagnosticRecorder::class) : null;

        if ($recorder instanceof LazyDiagnostics) {
            $recorder->reset();
        }

        if (app()->resolved(LifecycleDiagnostics::class)) {
            app(LifecycleDiagnostics::class)->reset();
        }
        $previousComponent = Context::get('diagnostics_component_module');
        Context::forget('diagnostics_component_module');
        $response = null;

        try {
            $response = $next($request);
            $response->headers->set('X-Request-ID', $id);

            return $response;
        } finally {
            $start = $request->attributes->get('diagnostics_start');

            if ($start !== null) {
                try {
                    $route = $request->route();
                    $module = $request->attributes->get('diagnostics_module', 'application');
                    $feature = $request->attributes->get('diagnostics_category', 'requests');
                    Diagnostics::context();
                    $actor = $request->attributes->get('diagnostics_actor');
                    $context = new ExecutionContext(
                        tenantId: $request->attributes->get('diagnostics_tenant_id'),
                        actor: is_array($actor) && ! empty($actor['guard']) ? new ActorContext($actor['id'], $actor['guard']) : new ActorContext,
                        requestId: $id,
                        correlationId: $id,
                        release: (string) config('custom.version', 'unknown'),
                        panel: $request->attributes->get('diagnostics_panel'),
                    );
                    $failed = $response === null || $response->getStatusCode() >= 500;
                    Diagnostics::record($module, $feature, $failed ? 'http.failed' : 'http.completed', fn (): array => [
                        'route' => $route?->getName() ?? 'unnamed',
                        'route_template' => $route?->uri() ?? 'unmatched',
                        'method' => $request->method(),
                        'status_code' => $response?->getStatusCode(),
                        'duration_ms' => round((hrtime(true) - $start) / 1000000, 2),
                        'result' => $response === null ? 'exception' : ($response->getStatusCode() < 400 ? 'completed' : 'rejected'),
                        'livewire' => $request->hasHeader('X-Livewire'),
                    ], $failed ? 'notice' : 'debug', $context);
                } catch (Throwable) {
                    // Optional measurements must never change exception rendering or response delivery.
                }
            }
            $previousComponent === null ? Context::forget('diagnostics_component_module') : Context::add('diagnostics_component_module', $previousComponent);
            $previous === null ? Context::forget('request_id') : Context::add('request_id', $previous);
            $previousCorrelation === null ? Context::forget('correlation_id') : Context::add('correlation_id', $previousCorrelation);
        }
    }
}
