<?php

declare(strict_types=1);

namespace Modules\Developer\Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Livewire\Component;
use Livewire\Livewire;
use Modules\Base\Contracts\ContextProvider;
use Modules\Base\DTOs\ExecutionContext;
use Modules\Base\Settings\SettingsContext;
use Modules\Base\Settings\SettingsRepository;
use Modules\Developer\Diagnostics\IncidentRecorder;
use Modules\Developer\Models\Issue;
use Modules\IAM\Authorization\ActorBoundary;
use Modules\IAM\Models\CentralUser;
use RuntimeException;
use Spatie\Permission\Models\Permission;
use Tests\Support\TestRecordSeeder;
use Tests\TestCase;

class IncidentPersistenceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'activitylog.enabled' => false,
            'diagnostics.database_logging.enabled' => true,
            'developer.alerts.enabled' => false,
        ]);
        self::assertSame(0, Artisan::call('migrate', ['--force' => true]));
    }

    public function test_request_correlation_finds_an_older_occurrence_and_respects_tenant_scope(): void
    {
        $recorder = app(IncidentRecorder::class);
        $record = [
            'module' => 'developer',
            'category' => 'services',
            'operation' => 'test.correlated',
            'details' => ['failure_code' => 'same_failure'],
        ];
        $recorder->record('error', $record, new ExecutionContext(requestId: 'first-request'));
        $recorder->record('error', $record, new ExecutionContext(requestId: 'latest-request'));
        $issue = Issue::query()->where('operation', 'test.correlated')->sole();
        self::assertSame('latest-request', $issue->request_key);
        self::assertSame($issue->id, Issue::query()
            ->correlatedTo('first-request')
            ->whereNull('tenant_key')
            ->sole()->id);
        self::assertSame(0, Issue::query()
            ->correlatedTo('first-request')
            ->where('tenant_key', 'another-tenant')
            ->count());
        self::assertSame(0, Issue::query()->correlatedTo('unknown-request')->count());
    }

    public function test_bootstrap_exception_reporting_does_not_require_an_available_context_provider(): void
    {
        $recorder = app(IncidentRecorder::class);
        unset($this->app[ContextProvider::class]);

        $recorder->message('error', 'Bootstrap failure', ['exception' => new RuntimeException('Original bootstrap failure')]);

        self::assertSame(0, Issue::count());
        $this->app->bind(ContextProvider::class, static function (): never {
            throw new RuntimeException('Context initialization failed');
        });

        $recorder->exception(new RuntimeException('Another bootstrap failure'));

        self::assertSame(0, Issue::count());
    }

    public function test_exception_reporting_persists_once_after_context_initialization(): void
    {
        $recorder = app(IncidentRecorder::class);
        $exception = new RuntimeException('Private failure details');

        $recorder->exception($exception);
        $recorder->exception($exception);

        $issue = Issue::query()->sole();
        self::assertSame(RuntimeException::class, $issue->evidence['details']['exception_class']);
        self::assertSame(1, (int) $issue->occurrences);
        self::assertStringNotContainsString('Private failure details', json_encode($issue->evidence, JSON_THROW_ON_ERROR));
    }

    public function test_warning_incidents_deduplicate_without_persisting_secrets(): void
    {
        $recorder = app(IncidentRecorder::class);
        $record = [
            'module' => 'developer',
            'category' => 'services',
            'operation' => 'test.incident',
            'details' => [
                'failure_code' => 'test_failure',
                'password' => 'private-password-fixture',
                'duration_ms' => 17,
            ],
        ];
        $recorder->record('warning', $record);
        $recorder->record('warning', $record);
        $issue = Issue::query()->where('operation', 'test.incident')->sole();
        self::assertSame(2, (int) $issue->occurrences);
        self::assertSame(2, $issue->getConnection()
            ->table('issue_occurrences')
            ->where('developer_issue_id', $issue->id)
            ->count());
        self::assertStringNotContainsString('private-password-fixture', json_encode($issue->evidence, JSON_THROW_ON_ERROR));
    }

    public function test_slow_central_livewire_updates_are_grouped_by_the_resolved_component(): void
    {
        Queue::fake();
        config([
            'diagnostics.modules.developer.categories.performance' => true,
            'diagnostics.thresholds.duration_ms' => 0,
        ]);

        foreach ([IncidentPerformanceProbe::class, SecondIncidentPerformanceProbe::class, IncidentPerformanceProbe::class] as $class) {
            $snapshot = Livewire::test($class)->snapshot;
            $this->postJson(app('livewire')->getUpdateUri(), ['components' => [[
                'snapshot' => json_encode($snapshot, JSON_THROW_ON_ERROR),
                'updates' => [],
                'calls' => [[
                    'path' => '',
                    'method' => '$refresh',
                    'params' => [],
                ]],
            ]]], ['X-Livewire' => 'true'])
                ->assertOk();
        }

        $components = Issue::query()
            ->where('operation', 'request.slow')
            ->get()
            ->filter(fn (Issue $issue): bool => ($issue->evidence['details']['route'] ?? null) === 'livewire.update')
            ->keyBy(fn (Issue $issue): ?string => $issue->evidence['details']['component'] ?? null);

        self::assertCount(2, $components, json_encode($components->keys(), JSON_THROW_ON_ERROR));
        self::assertSame(2, (int) $components[IncidentPerformanceProbe::class]->occurrences);
        self::assertSame(1, (int) $components[SecondIncidentPerformanceProbe::class]->occurrences);
    }

    public function test_repeated_queries_are_recorded_below_slow_request_threshold_with_safe_call_sites(): void
    {
        Queue::fake();
        config([
            'diagnostics.modules.developer.categories.performance' => true,
            'diagnostics.thresholds.duration_ms' => PHP_INT_MAX,
            'diagnostics.thresholds.queries' => PHP_INT_MAX,
            'diagnostics.thresholds.slow_query_ms' => PHP_INT_MAX,
            'diagnostics.thresholds.repeated_queries' => 3,
            'developer.auto_analyze' => true,
            'developer.issue_email.enabled' => true,
        ]);
        Route::get('/_test/repeated-queries', static function () {
            for ($iteration = 0; $iteration < 3; $iteration++) {
                DB::select("select 'literal-fixture' as marker, ? as parameter", ['bound-fixture']);
                DB::select("select 'literal-fixture' as marker, ? as parameter", ['bound-fixture-' . $iteration]);
            }

            return response('recorded');
        })->name('test.repeated-queries');

        $response = $this->get('/_test/repeated-queries')->assertOk();
        $issues = Issue::query()
            ->where('operation', 'query.repeated')
            ->orderBy('id')
            ->get()
            ->filter(fn (Issue $issue): bool => ($issue->evidence['details']['source_file'] ?? null) === 'Modules/Developer/tests/Feature/IncidentPersistenceTest.php')
            ->values();
        self::assertCount(2, $issues);
        self::assertNotSame($issues[0]->evidence['details']['source_line'], $issues[1]->evidence['details']['source_line']);

        foreach ($issues as $index => $issue) {
            $details = $issue->evidence['details'];
            self::assertSame('open', $issue->status);
            self::assertSame('test.repeated-queries', $details['route']);
            self::assertSame(200, $details['status_code']);
            self::assertSame(3, $details['count']);
            self::assertSame([1, 3][$index], $details['distinct_parameter_sets']);
            self::assertSame('select', $details['query_operation']);
            self::assertSame($response->headers->get('X-Request-ID'), $issue->request_key);
            self::assertSame('Modules/Developer/tests/Feature/IncidentPersistenceTest.php', $details['trace'][0]['file']);
            $metadata = $issue->getConnection()
                ->table('issue_occurrences')
                ->where('developer_issue_id', $issue->id)
                ->value('metadata');
            self::assertStringNotContainsString('literal-fixture', $metadata);
            self::assertStringNotContainsString('bound-fixture', $metadata);
            self::assertSame($details, json_decode($metadata, true, flags: JSON_THROW_ON_ERROR)['details']);
            self::assertFalse($issue->getConnection()->table('issue_analysis_requests')->where('developer_issue_id', $issue->id)->exists());
            self::assertFalse($issue->getConnection()->table('issue_deliveries')->where('developer_issue_id', $issue->id)->exists());
        }

        $this->get('/_test/repeated-queries')->assertOk();
        self::assertSame([2, 2], $issues->map(fn (Issue $issue): int => (int) $issue->fresh()->occurrences)
            ->all());

        config(['diagnostics.modules.developer.categories.performance' => false]);
        $this->get('/_test/repeated-queries')->assertOk();
        self::assertSame([2, 2], $issues->map(fn (Issue $issue): int => (int) $issue->fresh()->occurrences)
            ->all());

        $this->app->instance('env', 'production');

        try {
            config([
                'diagnostics.modules.developer.categories.performance' => true,
                'diagnostics.performance.deployed_sample_percent' => 0,
            ]);
            $this->get('/_test/repeated-queries')->assertOk();
            self::assertSame([2, 2], $issues->map(fn (Issue $issue): int => (int) $issue->fresh()->occurrences)
                ->all());
            config(['diagnostics.performance.deployed_sample_percent' => 100]);
            $this->get('/_test/repeated-queries')->assertOk();
            self::assertSame([3, 3], $issues->map(fn (Issue $issue): int => (int) $issue->fresh()->occurrences)
                ->all());
        } finally {
            $this->app->instance('env', 'testing');
        }
    }

    public function test_distinct_settings_queries_are_ignored_with_history_and_reopen_if_they_repeat_a_group(): void
    {
        Queue::fake();
        config([
            'diagnostics.modules.developer.categories.performance' => true,
            'diagnostics.thresholds.duration_ms' => 1000,
            'diagnostics.thresholds.repeated_queries' => 3,
        ]);
        $duplicate = false;
        Route::get('/_test/settings-query-disposition', static function () use (&$duplicate) {
            $name = config('base.central_connection');
            $context = new SettingsContext($name, 'central');
            DB::connection($name)->transaction(static function () use ($context, $duplicate): void {
                foreach ([$duplicate ? 'fixture-two' : 'fixture-one', 'fixture-two', 'fixture-three'] as $group) {
                    app(SettingsRepository::class)->load($context, $group);
                }
            });

            return response('recorded');
        })->name('test.settings-query-disposition');

        $this->get('/_test/settings-query-disposition')->assertOk();
        $issue = Issue::query()
            ->where('operation', 'query.repeated')
            ->get()
            ->sole(fn (Issue $issue): bool => ($issue->evidence['details']['route'] ?? null) === 'test.settings-query-disposition'
                && ($issue->evidence['details']['reason_code'] ?? null) === 'distinct_settings_groups');
        self::assertSame('ignored', $issue->status);
        self::assertSame(3, $issue->evidence['details']['distinct_parameter_sets']);
        $this->get('/_test/settings-query-disposition')->assertOk();
        self::assertSame('ignored', $issue->fresh()->status);
        self::assertSame(2, (int) $issue->fresh()->occurrences);

        $duplicate = true;
        $this->get('/_test/settings-query-disposition')->assertOk();
        self::assertSame('open', $issue->fresh()->status);
        self::assertSame(2, $issue->fresh()->evidence['details']['distinct_parameter_sets']);
        self::assertSame(['ignored', 'open'], DB::table('issue_events')
            ->where('developer_issue_id', $issue->id)
            ->orderBy('id')
            ->pluck('state')
            ->all());
    }

    public function test_account_status_checks_are_ignored_only_for_successful_requests_below_the_limits(): void
    {
        Queue::fake();
        config([
            'diagnostics.modules.developer.categories.performance' => true,
            'diagnostics.thresholds.duration_ms' => 1000,
            'diagnostics.thresholds.repeated_queries' => 3,
        ]);
        $actor = TestRecordSeeder::create(CentralUser::class, ['is_active' => true]);
        Route::post('/_test/account-query-disposition', static function () use ($actor) {
            for ($iteration = 0; $iteration < 3; $iteration++) {
                abort_unless(app(ActorBoundary::class)->allows($actor), 403);
            }

            return response('recorded');
        })->name('test.account-query-disposition');

        $this->post('/_test/account-query-disposition')->assertOk();
        $issue = Issue::query()
            ->where('operation', 'query.repeated')
            ->get()
            ->sole(fn (Issue $issue): bool => ($issue->evidence['details']['reason_code'] ?? null) === 'account_liveness_checks');
        self::assertSame('ignored', $issue->status);
        self::assertSame(1, $issue->evidence['details']['distinct_parameter_sets']);

        config(['diagnostics.thresholds.duration_ms' => 0]);
        $this->post('/_test/account-query-disposition')->assertOk();
        self::assertSame('open', $issue->fresh()->status);
        self::assertSame('open', Issue::query()->where('operation', 'request.slow')->sole()->status);
    }

    public function test_local_viewer_requires_signature_central_host_permission_and_local_environment(): void
    {
        $actor = TestRecordSeeder::create(CentralUser::class, []);
        $permission = Permission::findOrCreate('view_developer', 'web');
        $origin = 'http://insure360.test';
        config(['app.url' => $origin, 'tenancy.central_domains' => ['insure360.test']]);
        $this->actingAs($actor, 'web');

        app(IncidentRecorder::class)->record('warning', [
            'module' => 'developer',
            'category' => 'performance',
            'operation' => 'test.local-evidence',
            'details' => ['source_file' => 'Modules/Developer/app/Diagnostics/RequestMetrics.php', 'private_token' => 'secret-fixture'],
        ]);
        $issue = Issue::query()->where('operation', 'test.local-evidence')->sole();
        $link = URL::signedRoute('developer.local-issue', ['issue' => $issue->id], absolute: false);
        $this->get($origin . $link)->assertNotFound();

        $this->app->instance('env', 'local');
        $this->get($origin . $link)->assertForbidden();
        $actor->givePermissionTo($permission);
        $this->get($origin . route('developer.local-issue', ['issue' => $issue->id], absolute: false))->assertForbidden();
        $this->get('http://invalid.example.test' . $link)->assertNotFound();
        $this->get($origin . $link)
            ->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('Modules/Developer/app/Diagnostics/RequestMetrics.php')
            ->assertDontSee('secret-fixture');

        $occurrence = $issue->getConnection()
            ->table('issue_occurrences')
            ->where('developer_issue_id', $issue->id)
            ->sole();
        $historicalLink = URL::signedRoute('developer.local-issue', ['issue' => $issue->id, 'occurrence' => $occurrence->id], absolute: false);
        $this->get($origin . $historicalLink)->assertOk()->assertSee('Modules/Developer/app/Diagnostics/RequestMetrics.php');
        $missingLink = URL::signedRoute('developer.local-issue', ['issue' => $issue->id, 'occurrence' => 0], absolute: false);
        $this->get($origin . $missingLink)->assertNotFound();
    }

    public function test_disabled_database_incidents_do_not_persist(): void
    {
        config(['diagnostics.database_logging.enabled' => false]);
        app(IncidentRecorder::class)->record('warning', [
            'module' => 'developer',
            'category' => 'services',
            'operation' => 'test.disabled',
        ]);
        self::assertSame(0, Issue::query()->where('operation', 'test.disabled')->count());
    }
}

class IncidentPerformanceProbe extends Component
{
    public function render(): string
    {
        return '<div>Performance fixture</div>';
    }
}

class SecondIncidentPerformanceProbe extends IncidentPerformanceProbe {}
