<?php

declare(strict_types=1);

namespace Modules\CMS\Services;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Modules\CMS\Models\Category;
use Modules\CMS\Models\ContentVersion;
use Modules\CMS\Models\Hero;
use Modules\CMS\Models\Page;
use Modules\CMS\Models\Post;
use Modules\CMS\Models\ReusableSection;
use Modules\CMS\Models\Section;
use Modules\CMS\Models\SeoMeta;
use Modules\CMS\Support\VisualControls;
use Modules\IAM\Authorization\ActorBoundary;
use Modules\Base\Contracts\ModuleAccess;

/** Edits are a separate revision. Only publish replaces the live aggregate. */
class ContentDrafts
{
    public function authorize(Model $record, string $ability = 'update'): void
    {
        abort_unless(in_array($record::class, [Page::class, Post::class, Category::class, ReusableSection::class], true), 422);
        $actor = auth(false ? 'tenant' : 'web')->user();
        abort_unless(config('cms.enabled') && app(ModuleAccess::class)->decide('cms')->allowed() && app(ActorBoundary::class)->allows($actor, $record), 403);
        Gate::forUser($actor)->authorize($ability, $record->exists ? $record : $record::class);
    }

    public function state(Model $record): array
    {
        $this->authorize($record);

        if ($record->draft_payload !== null) {
            return $record->draft_payload;
        }
        $state = $record->attributesToArray();
        unset($state['draft_payload'], $state['draft_revision']);
        $state['sections'] = $record->sections()
            ->get()
            ->map(fn (Section $section): array => $section->attributesToArray())
            ->all();
        $state['seoMeta'] = $record->seoMeta?->attributesToArray() ?? [];

        if ($record instanceof Page) {
            $state['hero'] = $record->hero?->attributesToArray() ?? [];
        }

        return $state;
    }

    public function save(Model $content, array $state, int $revision, string $locale): Model
    {
        $creating = ! $content->exists;
        $this->authorize($content, $creating ? 'create' : 'update');
        $state = $this->normalizeVisualControls(app(DraftMedia::class)->stage($state));
        $this->validateState($state);

        return $content->getConnection()->transaction(function () use ($content, $state, $revision, $locale, $creating): Model {
            if ($creating) {
                $content->fill(array_intersect_key($state, array_flip($content->getFillable())));
                $content->status = 'draft';

                if ($content instanceof Page) {
                    $content->is_front_page = false;
                }
                $content->publish_at = null;
                $content->unpublish_at = null;
                $content->save();
            }
            $record = $content->newQuery()->lockForUpdate()->findOrFail($content->getKey());
            abort_unless((int) $record->draft_revision === $revision, 409, __('cms::labels.website.revision_conflict'));
            $base = $record->draft_payload ?? ($creating ? [] : $this->state($record));
            $state = array_intersect_key($state, array_flip([...$record->getFillable(), 'sections', 'hero', 'seoMeta']));
            $state = app(DraftMedia::class)->stage($state);
            $state = $this->translate($record, $state, $base, $locale);
            $this->validateState($state);
            $scheduled = filled($state['publish_at'] ?? null) ? Carbon::parse($state['publish_at']) : null;
            $record->forceFill([
                'draft_payload' => $state,
                'draft_revision' => $revision + 1,
                'draft_publish_at' => $scheduled,
                'scheduled_by_id' => $scheduled ? auth(false ? 'tenant' : 'web')->id() : $record->scheduled_by_id,
                'schedule_key' => $scheduled ? (string) Str::uuid() : $record->schedule_key,
                'publishing_error' => null,
            ])->save();
            $this->captureDraft($record, $state);

            return $record;
        });
    }

    public function publish(Model $content, int $revision): Model
    {
        $this->authorize($content);

        return $content->getConnection()->transaction(function () use ($content, $revision): Model {
            $record = $content->newQuery()->lockForUpdate()->findOrFail($content->getKey());
            abort_unless((int) $record->draft_revision === $revision && $record->draft_payload !== null, 409);
            $state = $record->draft_payload;
            $this->validateState($state);
            app(ContentLifecycle::class)->capture($record);
            $attributes = array_intersect_key($state, array_flip($record->getFillable()));
            unset($attributes['publish_at'], $attributes['unpublish_at']);
            $record->fill($attributes)
                ->forceFill([
                    'status' => 'published',
                    'publish_at' => null,
                    'draft_payload' => null,
                    'draft_revision' => $revision + 1,
                    'draft_publish_at' => null,
                    'unpublish_at' => $state['unpublish_at'] ?? null,
                ]);
            $record->applyPublicationSchedule(fn () => $record->save());
            $keep = [];

            foreach (array_values($state['sections'] ?? []) as $order => $data) {
                $section = isset($data['id']) && ! in_array((int) $data['id'], $keep, true) ? $record->sections()->find($data['id']) : null;
                $section ??= $record->sections()->make();
                $section->fill($this->owned($section, $data));
                $section->order = $order + 1;
                $section->save();
                $keep[] = $section->getKey();
            }
            $record->sections()->whereNotIn('id', $keep)->delete();

            foreach (['seoMeta', ...($record instanceof Page ? ['hero'] : [])] as $relation) {
                $data = $state[$relation] ?? [];

                if ($data === [] || ! array_filter($data, fn ($value) => $value !== null && $value !== '' && $value !== [])) {
                    continue;
                }

                if ($relation === 'hero' && empty($data['collection_ids'])) {
                    continue;
                }

                if ($relation === 'seoMeta' && ! filled($data['title'] ?? null)) {
                    $data['title'] = $state['title'] ?? ['en' => ''];
                }
                $related = $record->$relation()->first() ?? $record->$relation()->make();

                if ($relation === 'seoMeta' && isset($data['image_path'])) {
                    $data['image_path'] = app(DraftMedia::class)->path($data['image_path']);
                }
                $related->fill($this->owned($related, $data))->save();
            }
            app(ContentLifecycle::class)->capture($record->refresh());

            return $record;
        });
    }

    public function preview(Model $record, array $state, string $locale): Model
    {
        $this->authorize($record, $record->exists ? 'update' : 'create');
        $state = $this->translate($record, app(DraftMedia::class)->stage($state), $record->exists ? $this->state($record) : [], $locale);

        $state = $this->normalizeVisualControls($state);
        $this->validateState($state);
        $copy = clone $record;
        $copy->fill(array_intersect_key($state, array_flip($copy->getFillable())));
        $sections = collect(array_values($state['sections'] ?? []))
            ->map(function (array $data) use ($record): Section {
                $section = isset($data['id']) && $record->exists ? $record->sections()->with('media')->find($data['id']) : null;
                $section ??= new Section;
                $section->fill($this->owned($section, $data));
                $section->setRelation('media', $section->exists ? $section->media : collect());

                if ($section->reusable_section_id) {
                    $section->load('reusableSection');
                }

                return $section;
            });
        $copy->setRelation('sections', new Collection($sections->all()));

        foreach (['seoMeta' => SeoMeta::class, ...($copy instanceof Page ? ['hero' => Hero::class] : [])] as $relation => $class) {
            $related = $record->exists ? $record->$relation : null;
            $related = $related ? clone $related : new $class;
            $related->fill($this->owned($related, $state[$relation] ?? []));

            if (method_exists($related, 'media')) {
                $related->setRelation('media', $related->exists ? $related->media : collect());
            }
            $copy->setRelation($relation, $related);
        }

        return $copy;
    }

    private function normalizeVisualControls(array $state): array
    {
        foreach ($state['sections'] ?? [] as $sectionKey => $section) {
            $state['sections'][$sectionKey]['appearance'] = VisualControls::forPreview((array) ($section['appearance'] ?? []));

            foreach ($section['blocks'] ?? [] as $blockKey => $block) {
                $state['sections'][$sectionKey]['blocks'][$blockKey]['appearance'] = VisualControls::forPreview((array) ($block['appearance'] ?? []));

                foreach (['items_per_row', 'limit'] as $field) {
                    if (array_key_exists($field, $block) && ! is_numeric($block[$field])) {
                        unset($state['sections'][$sectionKey]['blocks'][$blockKey][$field]);
                    }
                }
            }
        }

        return $state;
    }

    public function validateState(array $state): void
    {
        validator($state, [
            'sections' => 'array|max:20',
            'sections.*.blocks' => 'array|max:20',
            'sections.*.title' => 'nullable',
            'sections.*.appearance' => 'nullable|array',
            'hero.collection_ids' => 'nullable|array|max:5',
        ])->validate();
        abort_if(strlen(json_encode($state, JSON_THROW_ON_ERROR)) > 1048576, 422);
        validator($state, [
            'publish_at' => 'nullable|date',
            'unpublish_at' => filled($state['publish_at'] ?? null) ? 'nullable|date|after:publish_at' : 'nullable|date',
        ])->validate();

        foreach ($state['sections'] ?? [] as $section) {
            app(BlockSchema::class)->normalize($section['blocks'] ?? [], true);
            VisualControls::validate($section['appearance'] ?? []);
        }
    }

    private function translate(Model $record, array $state, array $base, string $locale): array
    {
        abort_unless(array_key_exists($locale, config('laravellocalization.supportedLocales', ['en' => []])), 422);

        foreach ($record->getTranslatableAttributes() as $field) {
            if (isset($state[$field]) && is_string($state[$field])) {
                $translations = is_array($base[$field] ?? null) ? $base[$field] : [];
                $state[$field] = array_replace($translations, [$locale => $state[$field]]);
            }
        }

        foreach (['sections' => Section::class, 'seoMeta' => SeoMeta::class] as $relation => $class) {
            if (! isset($state[$relation])) {
                continue;
            }

            if ($relation === 'sections') {
                $existing = collect($base['sections'] ?? [])->keyBy('id');

                foreach ($state['sections'] as $key => $data) {
                    $state['sections'][$key] = $this->translate(new $class, $data, $existing->get($data['id'] ?? null, []), $locale);
                }
            } elseif (method_exists($class, 'getTranslatableAttributes')) {
                $state[$relation] = $this->translate(new $class, $state[$relation], $base[$relation] ?? [], $locale);
            }
        }

        if ($record instanceof Section) {
            foreach ($state['blocks'] ?? [] as $blockKey => $block) {
                foreach ($block['items'] ?? [] as $itemKey => $item) {
                    foreach (['title', 'description', 'message', 'button_text', 'url'] as $field) {
                        if (isset($item[$field]) && is_string($item[$field])) {
                            $old = $base['blocks'][$blockKey]['items'][$itemKey][$field] ?? [];
                            $state['blocks'][$blockKey]['items'][$itemKey][$field] = array_replace(is_array($old) ? $old : [], [$locale => $item[$field]]);
                        }
                    }
                }
            }
        }

        return $state;
    }

    private function owned(Model $record, array $data): array
    {
        return array_diff_key(array_intersect_key($data, array_flip($record->getFillable())), array_flip(['sectionable_type', 'sectionable_id', 'seoable_type', 'seoable_id', 'page_id']));
    }

    private function captureDraft(Model $record, array $state): void
    {
        $snapshot = [
            'schema_version' => 3,
            'kind' => 'draft',
            'state' => $state,
        ];
        ContentVersion::query()
            ->create([
                'content_type' => $record->getMorphClass(),
                'content_id' => $record->getKey(),
                'actor_id' => auth(false ? 'tenant' : 'web')->id(),
                'content_hash' => hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR)),
                'snapshot' => $snapshot,
                'created_at' => now(),
            ]);
    }
}
