<?php

declare(strict_types=1);

namespace Modules\CMS\Services;

use Illuminate\Support\Collection;
use Modules\CMS\DTOs\BlockItem;
use Modules\CMS\Models\Category;
use Modules\CMS\Models\Page;
use Modules\CMS\Models\Post;

/** The registry exposes public projections only. Models, fields, relations and sort keys are not user supplied. */
class DataSources
{
    public const MODELS = [
        'posts' => Post::class,
        'pages' => Page::class,
        'categories' => Category::class,
    ];

    public function options(): array
    {
        return collect(self::MODELS)
            ->mapWithKeys(fn ($class, $key) => [$key => __('cms::labels.website.' . $key)])
            ->all();
    }

    public function selectOptions(string $key, ?string $search = null, array $ids = []): array
    {
        $class = self::MODELS[$key] ?? null;

        if ($class === null) {
            return [];
        }
        $query = $class::query()->published();

        if ($search !== null && $search !== '') {
            $query->where('title', 'like', '%' . mb_substr($search, 0, 150) . '%');
        }

        if ($ids !== []) {
            $query->whereKey($ids);
        }

        return $query->latest('id')
            ->limit(50)
            ->get(['id', 'title'])
            ->mapWithKeys(fn ($record) => [$record->id => (string) $record->title])
            ->all();
    }

    public function records(string $key, array $options = []): Collection
    {
        $class = self::MODELS[$key] ?? null;

        if ($class === null) {
            return collect();
        }
        $query = $class::query()->published()->with($key === 'pages' ? 'seoMeta.media' : 'media');

        if (! empty($options['record_ids'])) {
            $query->whereKey($options['record_ids']);
        }

        if ($key === 'posts' && ! empty($options['category_id'])) {
            $query->where('category_id', (int) $options['category_id']);
        }
        $sort = in_array($options['sort'] ?? '', ['id', 'created_at', 'updated_at'], true) ? $options['sort'] : 'id';
        $direction = ($options['direction'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

        return $query->orderBy($sort, $direction)
            ->limit(max(1, min(50, (int) ($options['limit'] ?? 12))))
            ->get()
            ->map(fn ($record): BlockItem => new BlockItem(
                $record->getKey(),
                (string) $record->title,
                (string) $record->title,
                (string) ($record->hasAttribute('description') ? $record->description : ''),
                $record->getPublicUrl(),
                $key === 'pages' ? ($record->seoMeta?->media ?? collect()) : $record->media,
                __('cms::actions.website.read_more'),
                (string) ($record->hasAttribute('message') ? $record->message : '')
            ));
    }
}
