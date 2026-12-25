<?php

declare(strict_types=1);

namespace Modules\CMS\Filament\Resources\PageResource\Pages\Concerns;

use Illuminate\Contracts\View\View;
use Modules\CMS\Models\Page;
use Modules\CMS\Services\ContentDrafts;
use Modules\CMS\Services\PublicWebsitePayload;
use Modules\CMS\Services\WebsiteSeo;

trait HasPreviewModal
{
    public function getFooter(): ?View
    {
        return view('cms::filament.preview');
    }

    public function renderUnsavedPreview(): string
    {
        $class = static::getModel();
        $record = $this->record ?? new $class;
        $state = (array) $this->form->getRawState();
        $locale = $this->activeLocale ?? app()->getLocale();
        $previousLocale = app()->getLocale();

        try {
            app()->setLocale($locale);
            $copy = app(ContentDrafts::class)->preview($record, $state, $locale);
            $payload = app(PublicWebsitePayload::class)->make($copy, $copy instanceof Page ? 'page' : 'content', preview: true);

            return view('cms::app', ['payload' => $payload, 'seo' => app(WebsiteSeo::class)->prepare($copy->seoMeta, $copy)])->render();
        } finally {
            app()->setLocale($previousLocale);
        }
    }
}
