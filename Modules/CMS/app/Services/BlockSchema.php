<?php

declare(strict_types=1);

namespace Modules\CMS\Services;

use Illuminate\Validation\ValidationException;
use Modules\CMS\Enums\AspectRatioEnum;
use Modules\CMS\Support\VisualControls;

use function Illuminate\Support\enum_value;

class BlockSchema
{
    public const VERSION = 1;

    public function normalize(array $blocks, bool $strict = false): array
    {
        $result = [];

        if ($strict && (count($blocks) > 20 || strlen(json_encode($blocks, JSON_THROW_ON_ERROR)) > 131072)) {
            throw ValidationException::withMessages(['blocks' => 'A section supports at most 20 blocks and 128 KiB of block settings.']);
        }

        foreach (array_slice($blocks, 0, 20) as $block) {
            if (! is_array($block) || ! in_array($block['schema_version'] ?? 1, [1, '1'], true) || ! filter_var($block['block_type_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])) {
                if ($strict) {
                    throw ValidationException::withMessages(['blocks' => 'A block has an invalid type or unsupported schema version.']);
                }

                continue;
            }
            $source = $block['data_source'] ?? 'collection';
            $model = $this->modelKey((string) ($block['model_name'] ?? ''));

            if (! in_array($source, ['manual', 'collection', 'collection_query', 'model'], true) || $source === 'model' && $model === null) {
                if ($strict) {
                    throw ValidationException::withMessages(['blocks' => 'Select a supported public CMS data source.']);
                }

                continue;
            }
            $ids = array_values(array_unique(array_map('intval', array_filter((array) ($block['collection_ids'] ?? []), fn ($id): bool => filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false))));

            if ($strict && count($ids) > 50) {
                throw ValidationException::withMessages(['blocks' => 'A block supports at most 50 collection items.']);
            }
            VisualControls::validate($block['appearance'] ?? []);

            if ($strict) {
                VisualControls::validate(array_intersect_key($block, array_flip(['items_per_row', 'limit'])));
            }
            validator($block, [
                'items' => 'nullable|array|max:50',
                'items.*' => 'array',
                'record_ids' => 'nullable|array|max:50',
                'record_ids.*' => 'integer|min:1',
            ])->validate();
            $block['alignment'] = enum_value($block['alignment'] ?? '');
            $ratio = str_replace(':', '/', (string) enum_value($block['ratio'] ?? '16/9'));
            $normalized = [
                'schema_version' => self::VERSION,
                'block_type_id' => (int) $block['block_type_id'],
                'data_source' => $source,
                'model_name' => $model,
                'collection_ids' => array_slice($ids, 0, 50),
                'items_per_row' => max(1, min(4, (int) ($block['items_per_row'] ?? 3))),
                'alignment' => in_array($block['alignment'] ?? '', ['left', 'center', 'right'], true) ? $block['alignment'] : 'left',
                'ratio' => AspectRatioEnum::tryFrom($ratio)?->value ?? '16/9',
                'has_slides' => filter_var($block['has_slides'] ?? false, FILTER_VALIDATE_BOOLEAN),
            ];
            $normalized += [
                'is_active' => filter_var($block['is_active'] ?? true, FILTER_VALIDATE_BOOLEAN),
                'icon' => preg_match('/^ri-[a-z0-9-]{1,80}$/D', (string) ($block['icon'] ?? '')) ? $block['icon'] : null,
                'appearance' => array_intersect_key($block['appearance'] ?? [], VisualControls::RANGES),
                'limit' => max(1, min(50, (int) ($block['limit'] ?? 12))),
                'record_ids' => array_slice(array_values(array_filter(array_map('intval', $block['record_ids'] ?? []), fn ($id) => $id > 0)), 0, 50),
                'sort' => in_array($block['sort'] ?? '', ['id', 'created_at', 'updated_at'], true) ? $block['sort'] : 'id',
                'direction' => ($block['direction'] ?? 'desc') === 'asc' ? 'asc' : 'desc',
                'category_id' => max(0, (int) ($block['category_id'] ?? 0)),
                'form_id' => max(0, (int) ($block['form_id'] ?? 0)),
                'items' => array_map(fn (array $item): array => array_intersect_key($item, array_flip([
                    'title',
                    'description',
                    'message',
                    'url',
                    'button_text',
                    'icon',
                    'numeric_data',
                    'image',
                    'images',
                    'document',
                ])), array_values($block['items'] ?? [])),
            ];

            foreach ($normalized['items'] as $item) {
                foreach ([
                    'title' => 150,
                    'description' => 131072,
                    'message' => 10000,
                    'url' => 2048,
                    'button_text' => 150,
                ] as $field => $max) {
                    $raw = $item[$field] ?? [];
                    $values = is_array($raw) && (($raw['type'] ?? null) === 'doc')
                        ? [json_encode($raw, JSON_THROW_ON_ERROR)]
                        : (array) $raw;

                    foreach ($values as $value) {
                        if (is_array($value) && (($value['type'] ?? null) === 'doc')) {
                            $value = json_encode($value, JSON_THROW_ON_ERROR);
                        }
                        validator(['value' => $value], ['value' => 'nullable|string|max:' . $max])->validate();
                    }
                }
                validator($item, [
                    'title' => 'nullable',
                    'description' => 'nullable',
                    'message' => 'nullable',
                    'url' => 'nullable',
                    'button_text' => 'nullable',
                    'numeric_data' => 'nullable|string|max:100',
                    'icon' => 'nullable|string|max:100',
                ])->validate();
            }
            $result[] = $normalized;
        }

        return $result;
    }

    private function modelKey(string $value): ?string
    {
        return match ($value) {
            'posts', 'Post', 'Modules\\CMS\\Models\\Post', 'App\\Models\\CMS\\Post' => 'posts',
            'pages', 'Page', 'Modules\\CMS\\Models\\Page', 'App\\Models\\CMS\\Page' => 'pages',
            'categories', 'Category', 'Modules\\CMS\\Models\\Category', 'App\\Models\\CMS\\Category' => 'categories',
            default => null,
        };
    }
}
