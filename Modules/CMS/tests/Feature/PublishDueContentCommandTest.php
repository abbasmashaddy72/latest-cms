<?php

declare(strict_types=1);

namespace Modules\CMS\Tests\Feature;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Modules\Base\Events\ScheduledMaintenanceExecution;
use Modules\CMS\Jobs\PublishScheduledContent;
use Modules\CMS\Models\Page;
use Modules\CMS\Models\PublicationEvent;
use Modules\CMS\Models\ReusableSection;
use Modules\CMS\Services\ContentDrafts;
use Modules\CMS\Tests\Concerns\WebsiteTestCase;

class PublishDueContentCommandTest extends WebsiteTestCase
{
    public function test_fresh_reusable_section_schema_supports_drafts_and_scheduled_publication(): void
    {
        $section = ReusableSection::create([
            'title' => ['en' => 'Existing production section'],
            'slug' => 'existing-production-section',
            'status' => 'draft',
        ]);
        $this->artisan('cms:publish-due')->assertSuccessful();
        self::assertSame('existing-production-section', $section->fresh()->slug);
        self::assertNull($section->fresh()->draft_publish_at);
        self::assertSame(0, $section->fresh()->draft_revision);
        $this->editor->givePermissionTo('update_reusable::section');
        $draft = app(ContentDrafts::class)->save($section->fresh(), ['title' => 'Updated production section', 'publish_at' => now()->addHour()->toDateTimeString()], 0, 'en');
        self::assertSame(1, $draft->draft_revision);
        self::assertNotNull($draft->draft_payload);
        self::assertSame($draft->draft_payload, $draft->fresh()->draft_payload);
        $this->travel(2)->hours();
        $this->artisan('cms:publish-due')->assertSuccessful();
        self::assertSame('published', $section->fresh()->status);
        self::assertSame('Updated production section', $section->fresh()->title);
    }

    public function test_queued_dispatch_is_lightweight_and_the_handler_publishes_once_with_history(): void
    {
        $this->freezeTime();
        $page = Page::create([
            'title' => 'Queued publication',
            'slug' => 'queued-publication',
            'status' => 'draft',
            'publish_at' => now()->subMinute(),
        ]);
        Event::fake([ScheduledMaintenanceExecution::class]);
        $this->artisan('cms:publish-due', ['--all-tenants' => true, '--queued' => true])->assertSuccessful();
        self::assertSame('draft', $page->fresh()->status);
        Queue::assertPushed(PublishScheduledContent::class, 2);
        $job = new PublishScheduledContent;
        self::assertSame('redis_long', $job->connection);
        self::assertSame('long', $job->queue);
        self::assertSame(1, $job->tries);
        self::assertGreaterThan($job->timeout, $job->uniqueFor);
        $job->handle();
        $job->handle();
        self::assertSame('published', $page->fresh()->status);
        self::assertSame(1, PublicationEvent::query()
            ->where('content_id', $page->id)
            ->where('action', 'publish')
            ->count());
        self::assertFalse(tenancy()->initialized);
        self::assertSame($this->editor->id, auth('web')->id());
        Event::assertDispatched(ScheduledMaintenanceExecution::class, fn ($event): bool => $event->module === 'cms' && $event->status === 'completed');
    }

    public function test_publication_command_processes_due_content_once_and_restores_the_actor(): void
    {
        $this->freezeTime();
        $page = Page::create([
            'title' => 'Due command publication',
            'slug' => 'due-command',
            'status' => 'draft',
            'publish_at' => now()->subMinute(),
        ]);
        $future = Page::create([
            'title' => 'Future command publication',
            'slug' => 'future-command',
            'status' => 'draft',
            'publish_at' => now()->addHour(),
        ]);
        $this->artisan('cms:publish-due', ['--limit' => 1])->assertSuccessful();
        self::assertSame('published', $page->fresh()->status);
        self::assertSame('draft', $future->fresh()->status);
        self::assertSame($this->editor->id, auth('web')->id());
        self::assertFalse(tenancy()->initialized);
        $this->artisan('cms:publish-due', ['--limit' => 1])->assertSuccessful();
        self::assertSame(1, PublicationEvent::query()
            ->where('content_id', $page->id)
            ->where('action', 'publish')
            ->count());
    }

    public function test_conflicting_context_options_are_invalid_and_do_not_publish_central_content(): void
    {
        $page = Page::create([
            'title' => 'Untouched invalid command',
            'slug' => 'invalid-command',
            'status' => 'draft',
            'publish_at' => now()->subMinute(),
        ]);
        $this->artisan('cms:publish-due', ['--all-tenants' => true, '--tenant' => 'not-a-tenant'])
            ->expectsOutput('The --all-tenants option cannot be combined with --tenant or --after.')
            ->assertExitCode(2);
        self::assertSame('draft', $page->fresh()->status);
        self::assertSame(0, PublicationEvent::query()->count());
    }

    public function test_revoked_publication_authority_returns_failure_and_keeps_the_content_unpublished(): void
    {
        $page = Page::create([
            'title' => 'Revoked command publication',
            'slug' => 'revoked-command',
            'status' => 'draft',
            'publish_at' => now()->subMinute(),
        ]);
        $this->editor->revokePermissionTo('update_page');
        $this->artisan('cms:publish-due')->assertFailed();
        self::assertSame('draft', $page->fresh()->status);
        self::assertSame('authorization_revoked', $page->fresh()->publishing_error);
        self::assertSame(1, PublicationEvent::query()
            ->where('content_id', $page->id)
            ->where('outcome', 'denied')
            ->count());
        self::assertSame($this->editor->id, auth('web')->id());
    }
}
