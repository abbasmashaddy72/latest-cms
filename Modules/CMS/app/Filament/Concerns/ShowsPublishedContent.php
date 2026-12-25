<?php

declare(strict_types=1);

namespace Modules\CMS\Filament\Concerns;

use Modules\CMS\Models\Page;

trait ShowsPublishedContent
{
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $record = $this->getRecord();
        $locale = $this->activeLocale ?? app()->getLocale();
        $sections = $record->sections()
            ->get()
            ->map(function ($section) use ($locale): array {
                $state = $section->attributesToArray();

                foreach (['title', 'message'] as $key) {
                    $state[$key] = $section->getTranslation($key, $locale);
                }

                return $state;
            })->all();
        $data['sections'] = $sections;
        $data['seoMeta'] = $record->seoMeta?->attributesToArray() ?? [];

        if ($record instanceof Page) {
            $data['hero'] = $record->hero?->attributesToArray() ?? [];
        }

        return $data;
    }
}
