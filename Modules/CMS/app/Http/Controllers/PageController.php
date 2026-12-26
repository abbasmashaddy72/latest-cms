<?php

declare(strict_types=1);

namespace Modules\CMS\Http\Controllers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Modules\CMS\Models\Category;
use Modules\CMS\Models\Page;
use Modules\CMS\Models\Post;
use Modules\CMS\Models\ReusableSection;
use Modules\CMS\Services\ContentDrafts;
use Modules\CMS\Services\ContentPreview;
use Modules\CMS\Services\PublicWebsitePayload;
use Modules\CMS\Services\WebsiteSeo;

class PageController
{
    public function index(): View|JsonResponse
    {
        $page = Page::published()
            ->with([
                'seoMeta.media',
                'hero',
                'sections.media',
                'sections.reusableSection',
            ])
            ->where('is_front_page', true)
            ->firstOrFail();

        return $this->render($page, 'page');
    }

    public function show(Page $page): View|RedirectResponse|JsonResponse
    {
        $this->authorizeView($page);

        if ($page->is_front_page && ! request()->boolean('preview')) {
            return redirect()->route('welcome');
        }
        $page->loadMissing([
            'seoMeta.media',
            'hero',
            'sections.media',
            'sections.reusableSection',
        ]);

        return $this->render($page, 'page');
    }

    public function blogsShow(): View|JsonResponse
    {
        $page = Page::published()
            ->with(['media', 'seoMeta.media', 'sections.media', 'sections.reusableSection', 'hero'])
            ->where('slug', 'blogs')
            ->firstOrFail();

        $posts = Post::published()
            ->with(['seoMeta', 'media', 'category'])
            ->orderByRaw('COALESCE(published_at, created_at) DESC')
            ->orderByDesc('id')
            ->paginate(6);

        return $this->render($page, 'blogs', [
            'posts' => $this->formatPosts($posts),
            'pagination' => ['next' => $posts->nextPageUrl(), 'previous' => $posts->previousPageUrl()],
        ]);
    }

    public function categoryShow(Category $category): View|JsonResponse
    {
        $this->authorizeView($category);
        $category->loadMissing([
            'media',
            'seoMeta.media',
            'sections.media',
            'sections.reusableSection',
        ]);
        $posts = Post::published()
            ->with(['seoMeta', 'media', 'category'])
            ->where('category_id', $category->id)
            ->orderByRaw('COALESCE(published_at, created_at) DESC')
            ->orderByDesc('id')
            ->paginate(6);

        return $this->render($category, 'category', [
            'posts' => $this->formatPosts($posts),
            'pagination' => ['next' => $posts->nextPageUrl(), 'previous' => $posts->previousPageUrl()],
        ]);
    }

    private function formatPosts(\Illuminate\Contracts\Pagination\LengthAwarePaginator $posts): array
    {
        $draftMedia = app(\Modules\CMS\Services\DraftMedia::class);
        $smartImage = app(\Modules\CMS\Services\SmartImage::class);

        return $posts->getCollection()->map(function ($item) use ($draftMedia, $smartImage): array {
            $media = $item->getFirstMedia('image');
            $image = $media
                ? $smartImage->url($media, 960, 'content', 'webp')
                : $draftMedia->url($item->attachments['images'][0] ?? null);

            return [
                'title' => (string) $item->title,
                'url' => $item->getPublicUrl(),
                'excerpt' => \Illuminate\Support\Str::limit(strip_tags((string) ($item->message ?: $item->description)), 160),
                'image' => $image,
                'category' => $item->category ? (string) $item->category->title : null,
                'published_at' => ($item->published_at ?? $item->created_at)?->format('M d, Y'),
            ];
        })->all();
    }

    public function postShow(Post $post): View|JsonResponse
    {
        $this->authorizeView($post);
        $post->loadMissing([
            'media',
            'seoMeta.media',
            'category',
            'sections.media',
            'sections.reusableSection',
        ]);

        return $this->render($post, 'post');
    }

    public function reusableShow(ReusableSection $reusable): View|JsonResponse
    {
        $this->authorizeView($reusable);
        $reusable->loadMissing('seoMeta.media', 'sections.media');

        return $this->render($reusable, 'section');
    }

    public function render(Model $content, string $kind, array $extra = []): View|JsonResponse
    {
        $preview = request()->boolean('preview') && app(ContentPreview::class)->allows(request(), $content);

        if ($preview && $content->draft_payload !== null) {
            $content = app(ContentDrafts::class)->preview($content, $content->draft_payload, app()->getLocale());
        }

        $payload = app(PublicWebsitePayload::class)->make($content, $kind, $extra, preview: $preview);
        $seo = app(WebsiteSeo::class)->prepare($content->seoMeta, $content);

        // Reuse the public routes and their authorization checks; return only the
        // hydrated Vue data during in-app navigation instead of re-rendering HTML.
        if (! $preview && request()->header('X-CMS-Navigation') === '1'
            && str_contains((string) request()->header('Accept'), 'application/vnd.cms.page+json')) {
            return response()->json([
                'payload' => $payload,
                'meta' => array_intersect_key($seo, array_flip(['title', 'description', 'robots', 'canonical'])),
            ])
                ->header('Cache-Control', 'private, no-store')
                ->header('Vary', 'Accept, X-CMS-Navigation');
        }

        return view('cms::app', ['payload' => $payload, 'seo' => $seo]);
    }

    /**
     * @param Page|Post|Category|ReusableSection $model
     */
    private function authorizeView(Model $model): void
    {
        $model->refresh();
        $preview = app(ContentPreview::class)->allows(request(), $model);
        abort_if(request()->boolean('preview') && ! $preview, 404);
        abort_unless($model->newQuery()->published()->whereKey($model->getKey())->exists() || $preview, 404);
    }
}
