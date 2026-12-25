<?php

declare(strict_types=1);

namespace Modules\CMS\Http\Controllers;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Modules\CMS\Models\Category;
use Modules\CMS\Models\Page;
use Modules\CMS\Models\Post;
use Modules\CMS\Settings\WebsiteSettings;

class SitemapController
{
    private const TYPES = [
        'pages' => Page::class,
        'posts' => Post::class,
        'categories' => Category::class,
    ];

    private const PAGE_SIZE = 200;

    public function index(): Response
    {
        $maps = [];

        if (app(WebsiteSettings::class)->indexable) {
            foreach (self::TYPES as $type => $class) {
                $count = $this->query($class)->count();

                $pageCount = (int) min(5000, ceil($count / self::PAGE_SIZE));

                for ($page = 1; $page <= $pageCount; $page++) {
                    $maps[] = route('cms.sitemap.content', ['type' => $type, 'page' => $page]);
                }
            }
        }

        return response()->view('cms::sitemap.index', ['maps' => $maps])->header('Content-Type', 'application/xml; charset=UTF-8');
    }

    public function content(string $type, int $page): Response
    {
        abort_unless(isset(self::TYPES[$type]) && $page > 0 && $page <= 5000 && app(WebsiteSettings::class)->indexable, 404);
        $rows = $this->query(self::TYPES[$type])
            ->orderBy('id')
            ->forPage($page, self::PAGE_SIZE)
            ->get()
            ->map(fn ($record): array => ['url' => $record->getPublicUrl(), 'modified' => $record->updated_at->utc()->toAtomString()]);
        abort_if($rows->isEmpty(), 404);

        return response()->view('cms::sitemap.content', ['links' => $rows])->header('Content-Type', 'application/xml; charset=UTF-8');
    }

    public function pretty(): View
    {
        $maps = [];

        foreach (self::TYPES as $type => $class) {
            $maps[] = [
                'type' => $type,
                'count' => app(WebsiteSettings::class)->indexable ? $this->query($class)->count() : 0,
                'url' => route('cms.sitemap.content', ['type' => $type, 'page' => 1]),
            ];
        }

        return app(PageController::class)->render(new Page(['title' => __('cms::labels.website.sitemap')]), 'sitemap', ['maps' => $maps]);
    }

    public function robots(): Response
    {
        $enabled = app(WebsiteSettings::class)->indexable;
        $body = $enabled ? "User-agent: *\nDisallow: /cms\nDisallow: /portal\nDisallow: /central\nDisallow: /tenant\nDisallow: /insure360\nDisallow: /cms-media\nDisallow: /*?preview=\nSitemap: " . route('cms.sitemap') . "\n" : "User-agent: *\nDisallow: /\n";

        return response($body, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    /**
     * @param class-string<Page|Post|Category> $class
     * @return Builder<Page>|Builder<Post>|Builder<Category>
     */
    private function query(string $class): Builder
    {
        return $class::published()
            ->where(fn (Builder $query): Builder => $query->whereDoesntHave('seoMeta')
                ->orWhereHas('seoMeta', fn (Builder $query): Builder => $query->where('indexable', true)));
    }
}
