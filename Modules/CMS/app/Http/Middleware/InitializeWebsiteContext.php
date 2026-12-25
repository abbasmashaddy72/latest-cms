<?php

declare(strict_types=1);

namespace Modules\CMS\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\CMS\Settings\WebsiteSettings;
use Symfony\Component\HttpFoundation\Response;

class InitializeWebsiteContext
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless((bool) config('cms.enabled', true), 404);

        if (! $request->is('admin', 'admin/*', 'cms', 'cms/*')) {
            abort_unless(app(WebsiteSettings::class)->enabled, 404);
        }

        $response = $next($request);

        if ($request->boolean('preview')) {
            $response->headers->set('Cache-Control', 'private, no-store');
            $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
            $response->headers->set('Content-Security-Policy', "frame-ancestors 'self'");
        }

        return $response;
    }
}
