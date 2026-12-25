<?php

declare(strict_types=1);

namespace Modules\Developer\Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Queue;
use Modules\Base\Contracts\SensitiveOperationAudit;
use Modules\Developer\Jobs\SendIssueEmail;
use Modules\Developer\Models\Issue;
use Modules\Developer\Models\IssueDelivery;
use Modules\Developer\Services\IssueActions;
use Modules\IAM\Models\CentralUser;
use Spatie\Permission\Models\Permission;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\TestRecordSeeder;
use Tests\TestCase;

class IssueReviewTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        self::assertSame('testing', app()->environment());
        self::assertSame('sqlite', config('database.default'));
        self::assertSame(':memory:', config('database.connections.sqlite.database'));
        config(['activitylog.enabled' => false]);
        self::assertSame(0, Artisan::call('migrate', ['--force' => true]));
        $actor = TestRecordSeeder::create(CentralUser::class, []);

        foreach (['view_developer', 'manage_developer_issues'] as $permission) {
            $actor->givePermissionTo(Permission::findOrCreate($permission, 'web'));
        }
        $this->actingAs($actor, 'web');
        $this->app->instance(SensitiveOperationAudit::class, new class implements SensitiveOperationAudit
        {
            public function before(string $operation, mixed $subject, array $details = []): string
            {
                return 'review-fixture';
            }

            public function completed(string $operation, mixed $subject, string $receipt): void {}
        });
    }

    public function test_issue_has_central_tenant_relationship(): void
    {
        $issue = $this->issue('central-tenant-relation');
        self::assertSame('tenant_key', $issue->tenant()->getForeignKeyName());
        self::assertNull($issue->tenant);
    }

    public function test_review_keeps_suggestion_immutable_and_does_not_mark_incident_fixed(): void
    {
        $issue = $this->issue('owned');
        $id = $issue->getConnection()->table('issue_analyses')->insertGetId([
            'developer_issue_id' => $issue->id,
            'developer_id' => auth('web')->id(),
            'status' => 'review_required',
            'suggestion' => '{"cause":"fixture"}',
            'provider_metadata' => '{}',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        app(IssueActions::class)->reviewAnalysis($issue, $id, 'accepted_for_testing', 'Reviewed for isolated verification only');
        $saved = $issue->getConnection()
            ->table('issue_analyses')
            ->where('id', $id)
            ->first();
        self::assertSame('accepted_for_testing', $saved->status);
        self::assertSame('{"cause":"fixture"}', $saved->suggestion);
        self::assertSame('open', $issue->fresh()->status);
        self::assertSame(1, $issue->getConnection()
            ->table('issue_events')
            ->where('developer_issue_id', $issue->id)
            ->count());
    }

    public function test_stale_transition_does_not_overwrite_current_state(): void
    {
        $issue = $this->issue('stale');
        Issue::query()->whereKey($issue->id)->update(['status' => 'investigating']);

        try {
            app(IssueActions::class)->transition($issue, 'fixed', 'Stale reviewed incident update', 'fixture-change-reference');
            self::fail('Stale state was overwritten.');
        } catch (HttpException $exception) {
            self::assertSame(409, $exception->getStatusCode());
            self::assertSame('investigating', $issue->fresh()->status);
        }
    }

    public function test_issue_recovery_holds_expired_mail_without_replaying_a_delivery(): void
    {
        $this->freezeSecond();
        Queue::fake([SendIssueEmail::class]);
        $issue = $this->issue('mail-recovery');
        $delivery = [
            'developer_issue_id' => $issue->id,
            'event' => 'created',
            'status' => 'sending',
        ];
        $expired = IssueDelivery::create([
            ...$delivery,
            'event_key' => hash('sha256', 'expired'),
            'claim_token' => 'expired-claim',
            'claimed_until' => now()->subSecond(),
        ]);
        $active = IssueDelivery::create([
            ...$delivery,
            'event_key' => hash('sha256', 'active'),
            'claim_token' => 'active-claim',
            'claimed_until' => now()->addMinute(),
        ]);

        $this->artisan('developer:retry-issue-work')->assertSuccessful();
        $this->artisan('developer:retry-issue-work')->assertSuccessful();

        $expired->refresh();
        self::assertSame('delivery_uncertain', $expired->status);
        self::assertSame('transport_outcome_requires_review', $expired->failure_code);
        self::assertNull($expired->claim_token);
        self::assertNull($expired->claimed_until);
        self::assertSame('sending', $active->fresh()->status);
        self::assertSame('active-claim', $active->fresh()->claim_token);
        Queue::assertNotPushed(SendIssueEmail::class);
    }

    public function test_foreign_analysis_and_revoked_operator_are_denied_without_review_event(): void
    {
        $issue = $this->issue('owner-a');
        $foreign = $this->issue('owner-b');
        $id = $foreign->getConnection()->table('issue_analyses')->insertGetId([
            'developer_issue_id' => $foreign->id,
            'developer_id' => auth('web')->id(),
            'status' => 'review_required',
            'suggestion' => '{}',
            'provider_metadata' => '{}',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        try {
            app(IssueActions::class)->reviewAnalysis($issue, $id, 'rejected', 'Foreign proposal denial fixture');
            self::fail('Foreign proposal was reviewed.');
        } catch (HttpException $exception) {
            self::assertSame(404, $exception->getStatusCode());
        }
        auth('web')->user()->revokePermissionTo('manage_developer_issues');

        try {
            app(IssueActions::class)->reviewAnalysis($foreign, $id, 'rejected', 'Revoked operator denial fixture');
            self::fail('Revoked operator reviewed a proposal.');
        } catch (HttpException $exception) {
            self::assertSame(403, $exception->getStatusCode());
        }
        self::assertSame(0, $issue->getConnection()->table('issue_events')->count());
    }

    private function issue(string $key): Issue
    {
        return Issue::query()
            ->create([
                'fingerprint' => hash('sha256', $key),
                'kind' => 'exception',
                'severity' => 'error',
                'module' => 'developer',
                'release' => 'fixture',
                'operation' => 'fixture',
                'evidence' => [],
                'first_seen_at' => now(),
                'last_seen_at' => now(),
            ]);
    }
}
