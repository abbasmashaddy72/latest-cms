<?php

declare(strict_types=1);

namespace Modules\CMS\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Modules\CMS\Models\Category;
use Modules\CMS\Models\Page;
use Modules\CMS\Models\Post;
use Modules\CMS\Models\ReusableSection;
use Modules\IAM\Authorization\ActorBoundary;
use Modules\Base\Contracts\ModuleAccess;

class ContentPreview
{
    public function url(Model $content): string
    {
        $content = $content->fresh() ?? abort(404);
        $guard = false ? 'tenant' : 'web';
        $actor = auth($guard)->user();
        abort_unless(config('cms.enabled') && app(ModuleAccess::class)->decide('cms')->allowed() && app(ActorBoundary::class)->allows($actor, $content), 403);
        Gate::forUser($actor)->authorize('update', $content);
        [$route, $parameter] = match (true) {
            $content instanceof Page => ['page.show', 'page'],
            $content instanceof Post => ['post.show', 'post'],
            $content instanceof Category => ['category.show', 'category'],
            $content instanceof ReusableSection => ['cms.section.show', 'reusable'],
            default => abort(422),
        };

        return URL::temporarySignedRoute($route, now()->addMinutes(15), [
            $parameter => $content->slug,
            'preview' => 1,
            'preview_content' => $content->getKey(),
            'preview_revision' => app(ContentLifecycle::class)->revision($content),
            'preview_actor' => $actor->getKey(),
            'preview_context' => false ? (string) null : 'central',
        ]);
    }

    /**
     * @param Page|Post|Category|ReusableSection $content
     */
    public function allows(Request $request, Model $content): bool
    {
        $actor = auth(false ? 'tenant' : 'web')->user();

        return $request->boolean('preview') && $request->hasValidSignature() && (string) $request->query('preview_content') === (string) $content->getKey() && $request->query('preview_context') === (false ? (string) null : 'central') && $actor && (string) $request->query('preview_actor') === (string) $actor->getKey() && app(ActorBoundary::class)->allows($actor, $content) && config('cms.enabled') && app(ModuleAccess::class)->decide('cms')->allowed() && Gate::forUser($actor)->allows('view', $content) && Gate::forUser($actor)->allows('update', $content) && hash_equals(app(ContentLifecycle::class)->revision($content), (string) $request->query('preview_revision'));
    }
}
