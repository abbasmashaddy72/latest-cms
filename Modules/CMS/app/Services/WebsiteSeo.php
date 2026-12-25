<?php

declare(strict_types=1);

namespace Modules\CMS\Services;

use Illuminate\Database\Eloquent\Model;
use Modules\CMS\Models\Category;
use Modules\CMS\Models\Page;
use Modules\CMS\Models\Post;
use Modules\CMS\Models\ReusableSection;
use Modules\CMS\Settings\WebsiteSettings;
use Symfony\Component\HttpKernel\Exception\HttpException;

class WebsiteSeo
{
    /**
     * @param Page|Post|Category|ReusableSection|null $content
     */
    public function prepare(?object $meta = null, ?Model $content = null): array
    {
        $settings = app(WebsiteSettings::class);
        $configuredTitle = $settings->title;
        $siteName = ($configuredTitle ? $configuredTitle : (tenant()->name ?? config('app.name')));
        $metadataTitle = $meta?->title;
        $pageTitle = ($metadataTitle ? $metadataTitle : ($content->title ?? ''));
        $title = $pageTitle && $pageTitle !== $siteName ? $pageTitle . ' | ' . $siteName : $siteName;
        $contentDescription = $content?->hasAttribute('description') ? $content->getAttribute('description') : null;
        $metadataDescription = $meta?->description;
        $description = ($metadataDescription ? $metadataDescription : ($contentDescription ? $contentDescription : $settings->description));
        $canonical = $content?->exists ? $content->getPublicUrl() : route('welcome');

        if ($meta?->canonical_path && preg_match('~^/(?!/)[a-zA-Z0-9/_-]*$~D', $meta->canonical_path)) {
            $canonical = url($meta->canonical_path);
        }
        $indexable = ! request()->boolean('preview') && $settings->indexable && ($meta->indexable ?? true);
        $imageUrl = $this->openGraphImageUrl($meta);
        $schema = $this->structuredData($content, $title, $description, $canonical, $siteName, $imageUrl);

        return [
            'title' => $title,
            'description' => $description,
            'canonical' => $canonical,
            'robots' => $indexable ? 'index,follow' : 'noindex,nofollow',
            'type' => $content instanceof Post ? 'article' : 'website',
            'image' => $imageUrl,
            'schema' => json_encode($schema, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_THROW_ON_ERROR),
        ];
    }

    private function openGraphImageUrl(?object $meta): ?string
    {
        if ($meta?->hasAttribute('image_path') && $meta->image_path) {
            $url = app(DraftMedia::class)->url($meta->image_path, request()->boolean('preview'));

            if ($url) {
                return $url;
            }
        }
        $image = $meta?->media?->firstWhere('collection_name', 'og_image');

        if (! $image) {
            return null;
        }

        try {
            app(SmartImage::class)->authorize($image);

            return app(SmartImage::class)->url($image, 1280, 'content', 'jpg');
        } catch (HttpException) {
            return null;
        }
    }

    private function structuredData(?Model $content, string $title, ?string $description, string $canonical, string $siteName, ?string $imageUrl): array
    {
        $schema = [
            '@context' => 'https://schema.org',
            '@type' => $content instanceof Post ? 'BlogPosting' : 'WebPage',
            'name' => $title,
            'description' => strip_tags((string) $description),
            'url' => $canonical,
            'isPartOf' => [
                '@type' => 'WebSite',
                'name' => $siteName,
                'url' => route('welcome'),
            ],
        ];

        if ($content instanceof Post) {
            $schema['headline'] = (string) $content->title;
            $schema['dateModified'] = $content->updated_at?->toAtomString();
        }

        if ($imageUrl) {
            $schema['image'] = $imageUrl;
        }

        return $schema;
    }
}
