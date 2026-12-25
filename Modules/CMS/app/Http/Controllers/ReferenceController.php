<?php

declare(strict_types=1);

namespace Modules\CMS\Http\Controllers;

use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Modules\CMS\Models\Page;
use Modules\CMS\Services\PublicWebsitePayload;
use Modules\CMS\Services\WebsiteSeo;
use Modules\CMS\Settings\WebsiteSettings;
use Modules\IAM\Authorization\ActorBoundary;

class ReferenceController
{
    public function show(string $header, string $footer, string $surface, string $mode): Response
    {
        abort_unless(config('cms.references.enabled'), 404);
        $actor = auth(tenancy()->initialized ? 'tenant' : 'web')->user();
        abort_unless(app(ActorBoundary::class)->allows($actor), 403);
        Gate::forUser($actor)->authorize('viewAny', Page::class);
        $page = Page::published()
            ->where('is_reference', true)
            ->where('slug', 'cms-reference-blocks')
            ->with('seoMeta.media', 'sections.media')
            ->firstOrFail();
        $original = app(WebsiteSettings::class);
        $settings = clone $original;
        $settings->header_type = $header;
        $settings->footer_type = $footer;
        $settings->surface = $surface;
        $settings->mode = $mode;
        app()->instance(WebsiteSettings::class, $settings);

        try {
            return response()->view('cms::app', [
                'payload' => app(PublicWebsitePayload::class)->make($page, 'page', preview: true),
                'seo' => app(WebsiteSeo::class)->prepare($page->seoMeta, $page),
            ])->header('Cache-Control', 'private, no-store')->header('X-Robots-Tag', 'noindex, nofollow');
        } finally {
            app()->instance(WebsiteSettings::class, $original);
        }
    }
}
