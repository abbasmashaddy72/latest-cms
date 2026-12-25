<?php

declare(strict_types=1);

namespace Modules\CMS\Tests\Feature;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Modules\CMS\Models\ContentVersion;
use Modules\CMS\Models\Page;
use Modules\CMS\Models\PublicationEvent;
use Modules\CMS\Services\ContentLifecycle;
use Modules\IAM\Models\CentralUser;
use Modules\Tenant\Permissions\CentralPermissionSynchronizer;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\TestRecordSeeder;
use Tests\TestCase;

class CmsPublicationIntegrityTest extends TestCase
{
    use RefreshDatabase;

    private CentralUser $actor;

    protected function setUp(): void
    {
        parent::setUp();
        config(['activitylog.enabled' => false, 'cms.enabled' => true]);
        Queue::fake();
        app(CentralPermissionSynchronizer::class)->sync();
        $this->actor = TestRecordSeeder::create(CentralUser::class, []);
        $this->actor->givePermissionTo(['create_page', 'update_page', 'view_page', 'view_any_page']);
        $this->actingAs($this->actor, 'web');
    }

    public function test_capture_reloads_stale_attributes_and_deduplicates_current_snapshot(): void
    {
        $page = Page::create([
            'title' => 'Original',
            'slug' => 'original',
            'status' => 'draft',
        ]);
        $stale = $page->fresh();
        $page->update(['title' => 'Current']);
        $lifecycle = app(ContentLifecycle::class);
        $version = $lifecycle->capture($stale);
        self::assertSame('Current', $version->snapshot['attributes']['title']['en']);
        self::assertSame($version->id, $lifecycle->capture($stale)->id);
    }

    public function test_restoration_uses_an_owned_version_and_clears_all_schedule_state(): void
    {
        $page = Page::create([
            'title' => 'First',
            'slug' => 'first',
            'status' => 'draft',
        ]);
        $lifecycle = app(ContentLifecycle::class);
        $version = $lifecycle->capture($page);
        $page->update(['title' => 'Scheduled', 'publish_at' => now()->addHour()]);
        $page->forceFill(['publishing_error' => 'publication_failed'])->save();
        $lifecycle->restore($page, $version->id);
        self::assertSame('Scheduled', $page->title);
        self::assertSame('First', $page->draft_payload['title']['en']);
        self::assertNull($page->draft_publish_at);
        self::assertSame('draft', $page->status);
    }

    public function test_revoked_actor_cannot_restore_and_no_partial_change_is_committed(): void
    {
        $page = Page::create([
            'title' => 'Original',
            'slug' => 'original',
            'status' => 'draft',
        ]);
        $version = app(ContentLifecycle::class)->capture($page);
        $page->update(['title' => 'Current']);
        $this->actor->revokePermissionTo('update_page');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        try {
            app(ContentLifecycle::class)->restore($page, $version->id);
            self::fail('Restoration must reauthorize the current actor.');
        } catch (AuthorizationException) {
            self::assertSame('Current', $page->fresh()->title);
        }
    }

    public function test_due_actions_preserve_owner_restore_guard_and_apply_only_once(): void
    {
        $page = Page::create([
            'title' => 'Scheduled',
            'slug' => 'scheduled',
            'status' => 'draft',
            'publish_at' => now()->subMinute(),
            'unpublish_at' => now()->addHour(),
        ]);
        $key = $page->schedule_key;
        $other = TestRecordSeeder::create(CentralUser::class, []);
        $this->actingAs($other, 'web');
        $first = app(ContentLifecycle::class)->publishDue();
        self::assertSame(1, $first['published']);
        self::assertSame($other->id, auth('web')->id());
        $page->refresh();
        self::assertSame($this->actor->id, (int) $page->scheduled_by_id);
        self::assertSame($key, $page->schedule_key);
        self::assertSame(0, app(ContentLifecycle::class)->publishDue()['published']);
        self::assertSame(1, PublicationEvent::where('content_id', $page->id)->where('action', 'publish')->count());
        self::assertSame($page->getMorphClass(), PublicationEvent::where('content_id', $page->id)->where('action', 'publish')->sole()->content_type);
    }

    public function test_future_scheduled_published_status_does_not_expose_content_early(): void
    {
        $page = Page::create([
            'title' => 'Future',
            'slug' => 'future',
            'status' => 'published',
            'publish_at' => now()->addHour(),
        ]);
        self::assertFalse(Page::published()->whereKey($page->id)->exists());
    }

    public function test_expired_window_is_unpublished_without_a_transient_publish(): void
    {
        $page = Page::create([
            'title' => 'Expired',
            'slug' => 'expired',
            'status' => 'draft',
            'publish_at' => now()->subHours(2),
            'unpublish_at' => now()->subHour(),
        ]);
        $result = app(ContentLifecycle::class)->publishDue();
        self::assertSame(1, $result['unpublished']);
        self::assertSame(0, $result['published']);
        self::assertSame('unpublished', $page->fresh()->status);
    }

    public function test_other_content_versions_cannot_be_restored(): void
    {
        $one = Page::create([
            'title' => 'One',
            'slug' => 'one',
            'status' => 'draft',
        ]);
        $two = Page::create([
            'title' => 'Two',
            'slug' => 'two',
            'status' => 'draft',
        ]);
        $version = app(ContentLifecycle::class)->capture($one);
        $this->expectException(ModelNotFoundException::class);
        app(ContentLifecycle::class)->restore($two, $version->id);
    }

    public function test_recovery_requires_reason_and_creates_a_new_generation(): void
    {
        $page = Page::create([
            'title' => 'Failed',
            'slug' => 'failed',
            'status' => 'draft',
            'publish_at' => now()->subMinute(),
        ]);
        $old = $page->schedule_key;
        $page->forceFill(['publishing_error' => 'publication_failed'])->save();
        app(ContentLifecycle::class)->recover($page, 'Reviewed the content and the publication dates.');
        self::assertNotSame($old, $page->schedule_key);
        self::assertNull($page->publishing_error);
        $event = PublicationEvent::where('action', 'recover')->firstOrFail();
        self::assertSame('Reviewed the content and the publication dates.', $event->review_reason);
        self::assertStringNotContainsString('Reviewed', $event->getRawOriginal('review_reason'));
    }

    public function test_history_hash_tampering_fails_without_restoring(): void
    {
        $page = Page::create([
            'title' => 'Original',
            'slug' => 'original',
            'status' => 'draft',
        ]);
        $version = app(ContentLifecycle::class)->capture($page);
        ContentVersion::whereKey($version->id)->update(['content_hash' => str_repeat('0', 64)]);
        $this->expectException(HttpException::class);
        app(ContentLifecycle::class)->restore($page, $version->id);
    }
}
