<?php

declare(strict_types=1);

namespace Modules\Filament\Diagnostics;

use Filament\Facades\Filament;
use Illuminate\Contracts\View\Factory;
use Illuminate\Foundation\Exceptions\Renderer\Listener;
use Illuminate\Foundation\Exceptions\Renderer\Mappers\BladeMapper;
use Illuminate\Foundation\Exceptions\Renderer\Renderer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Modules\Base\Contracts\ActorAuthorizer;
use Modules\Base\Contracts\ContextProvider;
use Modules\Base\Contracts\ModuleAccess;
use Modules\Base\Diagnostics\SafeExceptionDetails;
use Modules\Base\Http\ErrorResponse;
use Symfony\Component\ErrorHandler\ErrorRenderer\HtmlErrorRenderer;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class LocalErrorPages
{
    public function capture(Response $response, Request $request, ?Throwable $exception = null): Response
    {
        if (! app()->isLocal() || ! $request->hasHeader('X-Livewire')
            || $response->getStatusCode() < 500 || $response->getStatusCode() > 599) {
            return $response;
        }

        try {
            $owner = $this->owner($request);
            if ($owner === null) {
                return $response;
            }

            $html = str_contains($response->headers->get('Content-Type', ''), 'text/html')
                ? $response->getContent()
                : ErrorResponse::make($request, $response->getStatusCode(), forceHtml: true)->getContent();
            $requestId = $request->attributes->get('request_id');
            $id = is_string($requestId) && Str::isUuid($requestId) ? $requestId : (string) Str::uuid();
            $url = $this->signedUrl($id);
            $snapshot = [
                'owner' => $owner,
                'host' => $request->getHost(),
                'tenant' => tenancy()->initialized ? (string) tenant('id') : null,
                'request_id' => $requestId,
                'captured_at' => now()->toIso8601String(),
                'path' => $request->path(),
                'status' => $response->getStatusCode(),
                'html' => $html,
            ];

            if ($exception !== null) {
                $snapshot['diagnostics'] = SafeExceptionDetails::summary($exception);
                $snapshot['trace'] = SafeExceptionDetails::trace($exception);
                $snapshot['debug_html'] = $this->debugHtml($request, $exception);
            }

            if (Storage::disk('local_error_pages')->put('local-error-pages/' . $id . '.enc', Crypt::encryptString(json_encode($snapshot, JSON_THROW_ON_ERROR)))) {
                $response->headers->set('X-Local-Error-URL', $url);
            }
        } catch (Throwable $exception) {
            report($exception);
        }

        return $response;
    }

    public function signedUrl(string $id): string
    {
        return rtrim((string) config('app.url'), '/') . URL::signedRoute('filament.local-error-page', ['id' => $id], absolute: false);
    }

    public function linkedUrl(?string $requestId, Request $request): ?string
    {
        if ($requestId === null || ! Str::isUuid($requestId)) {
            return null;
        }

        try {
            $snapshot = $this->read($requestId, $request);

            return ($snapshot['request_id'] ?? null) === $requestId ? $this->signedUrl($requestId) : null;
        } catch (Throwable) {
            return null;
        }
    }

    /** @return array<string, mixed> */
    public function read(string $id, Request $request): array
    {
        abort_unless(app()->isLocal(), 404);
        abort_unless(! tenancy()->initialized && in_array($request->getHost(), config('tenancy.central_domains', []), true), 404);
        $context = app(ContextProvider::class)->current();
        abort_unless(app(ModuleAccess::class)->decide('developer', $context)->allowed() && app(ActorAuthorizer::class)->allows('view_developer', $context), 403);
        $snapshot = $this->snapshot($id);
        if (($snapshot['tenant'] ?? null) === null) {
            abort_unless($snapshot['owner'] === $this->owner($request), 403);
        }

        return $snapshot;
    }

    public function matchesReport(string $id, Request $request, ?string $requestId, int $status): bool
    {
        abort_unless(app()->isLocal(), 404);
        $snapshot = $this->snapshot($id);
        $owner = $this->owner($request);
        $tenantId = tenancy()->initialized ? (string) tenant('id') : null;

        return $owner !== null
            && ($snapshot['owner'] ?? null) === $owner
            && ($snapshot['host'] ?? null) === $request->getHost()
            && ($snapshot['tenant'] ?? null) === $tenantId
            && ($snapshot['request_id'] ?? null) === $requestId
            && ($snapshot['status'] ?? null) === $status;
    }

    /** @return array<string, mixed> */
    private function snapshot(string $id): array
    {
        abort_unless(Str::isUuid($id), 404);
        // UUID validation above excludes separators and traversal characters.
        /** @psalm-taint-escape file */
        $snapshotId = strval($id);
        $path = 'local-error-pages/' . $snapshotId . '.enc';
        $disk = Storage::disk('local_error_pages');

        if (! $disk->exists($path)) {
            $disk = Storage::disk('local');
        }
        abort_unless($disk->exists($path), 404);

        return json_decode(Crypt::decryptString($disk->get($path)), true, flags: JSON_THROW_ON_ERROR);
    }

    private function debugHtml(Request $request, Throwable $exception): ?string
    {
        if (! config('app.debug') || ! app()->bound(Renderer::class)) {
            return null;
        }

        try {
            // Keep the failing exception and source frames. Exclude session headers,
            // request input, and unrelated query bindings from the saved page.
            $diagnosticRequest = Request::create($request->url(), $request->method());
            $renderer = new Renderer(app(Factory::class), new Listener, new HtmlErrorRenderer(true), app(BladeMapper::class), base_path());

            return $renderer->render($diagnosticRequest, $exception);
        } catch (Throwable) {
            return null;
        }
    }

    private function owner(Request $request): ?string
    {
        $guard = 'web';
        if (tenancy()->initialized) {
            $panelGuard = Filament::getCurrentPanel()?->getAuthGuard();
            $guard = in_array($panelGuard, ['tenant', 'customer', 'sub_agent'], true) ? $panelGuard : 'tenant';
        }
        $user = $request->user($guard);

        return $user ? $guard . ':' . $user::class . ':' . $user->getAuthIdentifier() : null;
    }
}
