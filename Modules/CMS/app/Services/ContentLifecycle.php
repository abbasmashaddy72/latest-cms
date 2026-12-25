<?php

declare(strict_types=1);

namespace Modules\CMS\Services;

use Illuminate\Auth\SessionGuard;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Modules\Base\Contracts\ContextProvider;
use Modules\Base\Diagnostics\Diagnostics;
use Modules\Base\Diagnostics\ModuleLog;
use Modules\CMS\Contracts\PublicationAlerts;
use Modules\CMS\Models\Category;
use Modules\CMS\Models\ContentVersion;
use Modules\CMS\Models\Page;
use Modules\CMS\Models\Post;
use Modules\CMS\Models\PublicationEvent;
use Modules\CMS\Models\ReusableSection;
use Modules\IAM\Authorization\ActorBoundary;
use Modules\Tenant\Services\ModuleManager;
use Throwable;

class ContentLifecycle
{
    /**
     * @param Page|Post|Category|ReusableSection $content
     */
    public function capture(Model $content): ContentVersion
    {
        return $content->getConnection()->transaction(function () use ($content): ContentVersion {
            $record = $this->locked($content);
            $this->authorize($record, $content->wasRecentlyCreated ? 'create' : 'update');

            return $this->snapshot($record);
        });
    }

    /**
     * @param Page|Post|Category|ReusableSection $content
     */
    public function revision(Model $content): string
    {
        $record = $content->fresh() ?? abort(404);
        $this->authorize($record);
        $value = [
            $record->attributesToArray(),
            $record->sections()
                ->get()
                ->map(fn (Model $section): array => $section->attributesToArray())
                ->all(),
            $record->seoMeta?->attributesToArray(),
            $record instanceof Page ? $record->hero?->attributesToArray() : null,
        ];

        return hash('sha256', json_encode($value, JSON_THROW_ON_ERROR));
    }

    /**
     * @param Page|Post|Category|ReusableSection $content
     */
    public function versions(Model $content): array
    {
        $record = $content->fresh() ?? abort(404);
        $this->authorize($record);

        return ContentVersion::query()
            ->where('content_type', $record->getMorphClass())
            ->where('content_id', $record->getKey())
            ->latest('id')
            ->limit(100)
            ->get()
            ->mapWithKeys(fn (ContentVersion $version): array => [$version->id => '#' . $version->id . ' · ' . $version->created_at->toDateTimeString()])
            ->all();
    }

    /**
     * @param Page|Post|Category|ReusableSection $content
     */
    public function restore(Model $content, int $versionId): void
    {
        $this->authorize($content);
        $version = ContentVersion::query()
            ->where('content_type', $content->getMorphClass())
            ->where('content_id', $content->getKey())
            ->findOrFail($versionId);
        $snapshot = $version->snapshot;
        abort_unless(in_array($snapshot['schema_version'] ?? null, [1, 2, 3], true)
            && hash_equals($version->content_hash, hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR))), 422);
        $state = ($snapshot['schema_version'] ?? null) === 3 ? $snapshot['state'] : array_replace($snapshot['attributes'], [
            'sections' => $snapshot['sections'] ?? [],
            'seoMeta' => $snapshot['seo'] ?? [],
            'hero' => $snapshot['hero'] ?? [],
        ]);
        $state['publish_at'] = null;
        $state['unpublish_at'] = null;
        app(ContentDrafts::class)->save($content, $state, (int) $content->fresh()->draft_revision, app()->getLocale());
        $content->refresh();
    }

    /**
     * A recovery requires a reason and creates a fresh schedule generation.
     *
     * @param Page|Post|Category|ReusableSection $content
     */
    public function recover(Model $content, string $reason): void
    {
        validator(['reason' => $reason], ['reason' => 'required|string|min:10|max:500'])->validate();
        $content->getConnection()->transaction(function () use ($content, $reason): void {
            $record = $this->locked($content);
            $this->authorize($record);
            abort_unless($record->publishing_error && ($record->publish_at || $record->draft_publish_at || $record->unpublish_at), 409, 'There is no failed schedule to recover.');
            $oldKey = $record->schedule_key ?? (string) Str::uuid();
            $this->event($record, $oldKey, 'recover', 'reviewed', 'operator_review', $reason);
            $record->forceFill([
                'publishing_error' => null,
                'schedule_key' => (string) Str::uuid(),
                'scheduled_by_id' => $this->actor()->getAuthIdentifier(),
            ])->save();
            $this->snapshot($record);
        });
        $content->refresh();
    }

    public function publishDue(): array
    {
        $result = [
            'published' => 0,
            'unpublished' => 0,
            'denied' => 0,
            'failed' => 0,
            'stale' => 0,
        ];

        if (! config('cms.enabled') || ! app(ModuleManager::class)->isAvailable('cms')) {
            return $result;
        }
        $limit = max(1, min(500, (int) config('cms.publishing.batch_size', 100)));

        foreach ([Page::class, Post::class, Category::class, ReusableSection::class] as $class) {
            $items = $class::query()
                ->whereNull('publishing_error')
                ->where(fn ($query) => $query->where('publish_at', '<=', now())->orWhere('draft_publish_at', '<=', now())->orWhere('unpublish_at', '<=', now()))
                ->orderBy('id')
                ->limit($limit)
                ->get();

            foreach ($items as $content) {
                /** @var SessionGuard $guard */
                $guard = auth(tenancy()->initialized ? 'tenant' : 'web');
                $previous = $guard->user();

                try {
                    $outcome = $content->getConnection()->transaction(function () use ($content, $guard): string {
                        $record = $this->locked($content);

                        if ($record->publishing_error || $record->schedule_key !== $content->schedule_key
                            || $record->scheduled_by_id !== $content->scheduled_by_id) {
                            return 'stale';
                        }
                        $action = $record->unpublish_at?->lte(now()) ? 'unpublish' : (($record->publish_at?->lte(now()) || $record->draft_publish_at?->lte(now())) ? 'publish' : null);

                        if ($action === null) {
                            return 'stale';
                        }
                        $provider = config('auth.guards.' . (tenancy()->initialized ? 'tenant' : 'web') . '.provider');
                        $userClass = config('auth.providers.' . $provider . '.model');
                        $actor = $userClass::find($record->scheduled_by_id);
                        $guard->forgetUser();

                        if ($actor) {
                            $guard->setUser($actor);
                        }
                        $key = $record->schedule_key ?? (string) Str::uuid();
                        $record->schedule_key = $key;

                        if (! $this->allowed($record)) {
                            $record->forceFill(['publishing_error' => 'authorization_revoked'])->save();
                            $this->event($record, $key, $action, 'denied', 'authorization_revoked');

                            return 'denied';
                        }

                        if ($action === 'publish' && $record->draft_payload !== null) {
                            $record = app(ContentDrafts::class)->publish($record, (int) $record->draft_revision);
                        }
                        $attributes = $action === 'unpublish'
                            ? [
                                'status' => 'unpublished',
                                'publish_at' => null,
                                'unpublish_at' => null,
                            ]
                            : ['status' => 'published', 'publish_at' => null];
                        $record->applyPublicationSchedule(fn (Model $record): bool => $record->forceFill($attributes)->save());
                        $this->snapshot($record);
                        $this->event($record, $key, $action, 'applied');

                        return $action === 'publish' ? 'published' : 'unpublished';
                    });
                    $result[$outcome]++;
                } catch (Throwable) {
                    $this->recordFailure($content);
                    $result['failed']++;
                } finally {
                    $guard->forgetUser();

                    if ($previous) {
                        $guard->setUser($previous);
                    }
                }
            }
        }

        return $result;
    }

    /**
     * @param Page|Post|Category|ReusableSection $content
     */
    private function recordFailure(Model $content): void
    {
        $content->getConnection()->transaction(function () use ($content): void {
            $record = $this->locked($content);

            if ($record->schedule_key !== $content->schedule_key || $record->publishing_error) {
                return;
            }
            $key = $record->schedule_key ?? (string) Str::uuid();
            $record->forceFill(['schedule_key' => $key, 'publishing_error' => 'publication_failed'])->save();
            $this->event($record, $key, 'schedule', 'failed', 'publication_failed');
        });
    }

    /**
     * @param Page|Post|Category|ReusableSection $record
     */
    private function snapshot(Model $record): ContentVersion
    {
        $record->unsetRelations();
        $sections = $record->sections()->with('media')->get();
        $snapshot = [
            'schema_version' => 2,
            'attributes' => $record->attributesToArray(),
            'sections' => $sections->map(fn (Model $section): array => $section->attributesToArray())
                ->all(),
            'seo' => $record->seoMeta?->attributesToArray(),
            'media_references' => $sections
                ->flatMap(fn ($section) => $section->media->toBase()->map(fn ($media): array => [
                    'id' => $media->getKey(),
                    'uuid' => $media->uuid,
                    'updated_at' => (string) $media->updated_at,
                ]))
                ->values()
                ->all(),
        ];

        if ($record instanceof Page) {
            $snapshot['hero'] = $record->hero?->attributesToArray();
        }
        $hash = hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR));
        $last = ContentVersion::query()
            ->where('content_type', $record->getMorphClass())
            ->where('content_id', $record->getKey())
            ->latest('id')
            ->first();

        if ($last?->content_hash === $hash) {
            return $last;
        }

        return ContentVersion::query()
            ->create([
                'content_type' => $record->getMorphClass(),
                'content_id' => $record->getKey(),
                'actor_id' => $this->actor()?->getAuthIdentifier(),
                'content_hash' => $hash,
                'snapshot' => $snapshot,
                'created_at' => now(),
            ]);
    }

    /**
     * @param Page|Post|Category|ReusableSection $record
     */
    private function event(Model $record, string $key, string $action, string $outcome, ?string $reason = null, ?string $reviewReason = null): void
    {
        $event = PublicationEvent::query()
            ->firstOrCreate(
                ['operation_hash' => hash('sha256', $record->getMorphClass() . ':' . $record->getKey() . ':' . $key . ':' . $action)],
                [
                    'content_type' => $record->getMorphClass(),
                    'content_id' => $record->getKey(),
                    'schedule_key' => $key,
                    'action' => $action,
                    'outcome' => $outcome,
                    'reason' => $reason,
                    'review_reason' => $reviewReason,
                    'actor_id' => $this->actor()?->getAuthIdentifier(),
                    'created_at' => now(),
                ]
            );

        if ($event->wasRecentlyCreated && Diagnostics::enabled('cms', 'services.publishing')) {
            $context = app(ContextProvider::class)->current();
            $record->getConnection()->afterCommit(fn () => Diagnostics::record('cms', 'services.publishing', 'cms.publication_state', fn (): array => ['operation' => $action, 'result' => $outcome], 'debug', $context));
        }

        if ($event->wasRecentlyCreated && in_array($outcome, ['denied', 'failed'], true)) {
            $record->getConnection()->afterCommit(function () use ($record, $event): void {
                try {
                    app(PublicationAlerts::class)->enqueue($record, $event);
                } catch (Throwable) {
                    ModuleLog::write('cms', 'publishing', 'publication_alert_could_not_enqueue', 'warning', ['event_id' => $event->getKey()]);
                }
            });
        }
    }

    /**
     * @param Page|Post|Category|ReusableSection $content
     * @return Page|Post|Category|ReusableSection
     */
    private function locked(Model $content): Model
    {
        abort_unless(in_array($content::class, [Page::class, Post::class, Category::class, ReusableSection::class], true), 422);

        return $content->newQuery()
            ->whereKey($content->getKey())
            ->lockForUpdate()
            ->firstOrFail();
    }

    private function actor(): mixed
    {
        return auth(tenancy()->initialized ? 'tenant' : 'web')->user();
    }

    /**
     * @param Page|Post|Category|ReusableSection $content
     */
    private function allowed(Model $content): bool
    {
        return config('cms.enabled') && app(ModuleManager::class)->isAvailable('cms') && app(ActorBoundary::class)->allows($this->actor(), $content)
            && Gate::forUser($this->actor())->allows('update', $content);
    }

    /**
     * @param Page|Post|Category|ReusableSection $content
     */
    private function authorize(Model $content, string $ability = 'update'): void
    {
        abort_unless(config('cms.enabled') && app(ModuleManager::class)->isAvailable('cms') && app(ActorBoundary::class)->allows($this->actor(), $content), 403);
        Gate::forUser($this->actor())->authorize($ability, $ability === 'create' ? $content::class : $content);
    }
}
