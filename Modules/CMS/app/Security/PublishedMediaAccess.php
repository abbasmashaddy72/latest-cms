<?php

declare(strict_types=1);

namespace Modules\CMS\Security;

use Illuminate\Database\Eloquent\Model;
use Modules\Base\Contracts\PublicMediaAccess;
use Modules\Base\Models\SettingAsset;
use Modules\CMS\Models\Category;
use Modules\CMS\Models\Collection;
use Modules\CMS\Models\Page;
use Modules\CMS\Models\Post;
use Modules\CMS\Models\ReusableSection;
use Modules\CMS\Models\Section;
use Modules\CMS\Models\SeoMeta;
use Modules\CMS\Services\PublicCollectionMedia;
use Modules\Tenant\Models\Tenant;

class PublishedMediaAccess implements PublicMediaAccess
{
    public function allows(Model $owner, string $collection, ?string $mime): bool
    {
        $image = in_array($mime, [
            'image/png',
            'image/jpeg',
            'image/webp',
        ], true);

        if ($owner instanceof SettingAsset || $owner instanceof Tenant) {
            return $image && in_array($collection, [
                'light_logo',
                'dark_logo',
                'favicon',
            ], true);
        }

        if ($owner instanceof Collection) {
            return ($image || $mime === 'application/pdf') && app(PublicCollectionMedia::class)->allows($owner);
        }

        if ($owner instanceof SeoMeta) {
            $content = $owner->seoable;

            return $image && $collection === 'og_image' && $content
                && $content->newQuery()->published()->whereKey($content->getKey())->exists();
        }

        if ($owner instanceof Section) {
            $content = $owner->sectionable;

            return ($image || $mime === 'application/pdf') && $owner->is_active && $content && $content->newQuery()->published()->whereKey($content->getKey())->exists();
        }

        // Public visibility is a publication decision, independent of an arbitrary disk name.
        if ((explode(chr(92), $owner::class)[1] ?? null) !== 'CMS' || ! method_exists($owner, 'scopePublished')) {
            return false;
        }

        /** @var Page|Post|Category|ReusableSection $owner */
        if (! $owner->newQuery()->published()->whereKey($owner->getKey())->exists()) {
            return false;
        }

        return $image || $mime === 'application/pdf';
    }
}
