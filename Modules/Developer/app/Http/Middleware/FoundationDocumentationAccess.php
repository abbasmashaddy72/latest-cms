<?php

declare(strict_types=1);

namespace Modules\Developer\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use LaRecipe\Domains\Content\Services\SetRegistry;
use LaRecipe\Domains\Delivery\Services\RequestResolver;
use Modules\IAM\Authorization\ActorBoundary;
use Symfony\Component\HttpFoundation\Response;

class FoundationDocumentationAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_if(tenancy()->initialized, 403);
        $actor = Auth::guard('web')->user();
        abort_unless($actor !== null, 401);
        abort_unless(app(ActorBoundary::class)->allows($actor), 403);
        $actor->unsetRelation('permissions')->unsetRelation('roles');
        $internal = app()->environment([
            'local',
            'development',
            'testing',
        ]);
        $fullAccess = ($internal || Gate::forUser($actor)
            ->allows('view_private_documentation')) && Gate::forUser($actor)->allows('view_documentation');

        $routeName = $request->route()?->getName();
        $setKey = (string) $request->route('larecipeSet', config('larecipe.default', 'docs'));

        if ($routeName === "larecipe.{$setKey}.asset") {
            abort_unless($fullAccess, 403);

            return $this->nextCentral($request, $next);
        }

        if ($routeName !== "larecipe.{$setKey}.page") {
            abort_unless($fullAccess, 403);

            return $this->nextCentral($request, $next);
        }

        $set = app(SetRegistry::class)->get($setKey);
        $path = (string) $request->route('path', '');

        if (! is_dir(storage_path('test-reports'))) {
            mkdir(storage_path('test-reports'), 0775, true);
        }
        file_put_contents(storage_path('test-reports/root-doc-route-debug.json'), json_encode([
            'route' => $routeName,
            'path' => $path,
            'environment' => app()->environment(),
            'full_access' => $fullAccess,
            'operations_permission' => Gate::forUser($actor)->allows('view_documentation_operations'),
            'actor' => $actor->getAuthIdentifier(),
        ], JSON_PRETTY_PRINT));

        if (trim($path, '/') === '' && ! $fullAccess && Gate::forUser($actor)->allows('view_documentation_operations')) {
            return redirect()->route("larecipe.{$setKey}.page", ['path' => $set->defaultVersion()->id . '/operations']);
        }

        $docs = app(RequestResolver::class)->resolve($set, $path, $request);
        $version = $docs->version;
        $page = $docs->path;

        abort_unless($set->version($version) !== null && preg_match('/^[a-z][a-z0-9-]*$/D', $page), 404);
        $path = resource_path('docs/source-map.json');
        abort_unless(is_file($path), 503);
        $map = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        $definition = $map['pages'][$version . '/' . $page] ?? null;

        if ($definition === null) {
            // Preserve existing internal pages behind the same explicit authorization.
            abort_unless($fullAccess && in_array($page, config('foundation.documentation.legacy_pages', []), true), 403);
        } else {
            $allowed = $definition['audience'] === 'operations' ? Gate::forUser($actor)
                ->allows($definition['permission']) : $fullAccess && Gate::forUser($actor)
                ->allows($definition['permission']);
            abort_unless($allowed, 403);
        }

        return $this->nextCentral($request, $next);
    }

    private function nextCentral(Request $request, Closure $next): Response
    {
        $previous = Auth::getDefaultDriver();

        try {
            Auth::shouldUse('web');

            return $next($request);
        } finally {
            Auth::shouldUse($previous);
        }
    }
}
