<?php

declare(strict_types=1);

namespace Modules\CMS\Http\Middleware;

use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Modules\CMS\Settings\WebsiteSettings;
use Modules\Filament\Support\PanelIds;
use Modules\Tenant\Services\ModuleManager;
use Modules\Tenant\Services\TenantContext;
use Stancl\Tenancy\Exceptions\TenantCouldNotBeIdentifiedOnDomainException;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomain;
use Symfony\Component\HttpFoundation\Response;

class InitializeWebsiteContext
{
    public function handle(Request $request, Closure $next): Response
    {
        return app(TenantContext::class)->central(function () use ($request, $next): Response {
            if (! in_array(strtolower($request->getHost()), array_map('strtolower', config('tenancy.central_domains', [])), true)) {
                try {
                    return app(InitializeTenancyByDomain::class)->handle($request, fn (Request $request): Response => $this->serve($request, $next));
                } catch (TenantCouldNotBeIdentifiedOnDomainException) {
                    abort(404);
                }
            }

            return $this->serve($request, $next);
        });
    }

    private function serve(Request $request, Closure $next): Response
    {
        $cmsAvailable = config('cms.enabled') && app(ModuleManager::class)->isAvailable('cms');

        if (! $cmsAvailable && tenancy()->initialized && $request->routeIs('welcome') && tenant()->hasPanel(PanelIds::TENANT)) {
            return redirect()->to(Filament::getPanel(PanelIds::TENANT)->getUrl());
        }

        abort_unless($cmsAvailable, 404);
        $panel = null;
        $previousGuard = null;

        if ($request->is('cms', 'cms/*')) {
            $panel = Filament::getPanel('cms');
            $previousGuard = $panel->getAuthGuard();
            $panel->authGuard(tenancy()->initialized ? 'tenant' : 'web');
        } else {
            abort_unless(app(WebsiteSettings::class)->enabled, 404);
        }

        try {
            $response = $next($request);

            if ($request->boolean('preview')) {
                $response->headers->set('Cache-Control', 'private, no-store');
                $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
                $response->headers->set('Content-Security-Policy', "frame-ancestors 'self'");
            }

            return $response;
        } finally {
            if ($panel) {
                $panel->authGuard($previousGuard);
            }
        }
    }
}
