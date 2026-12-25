<?php

declare(strict_types=1);

namespace Modules\Security\Tests\Feature;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use LogicException;
use Modules\Base\Contracts\ContextProvider;
use Modules\Base\Diagnostics\Redactor;
use Modules\Base\Tests\Concerns\TenantTestFixtures;
use Modules\IAM\Models\CentralUser;
use Modules\IAM\Models\TenantUser;
use Modules\Security\Contracts\ImpersonationBroker;
use Modules\Security\Contracts\MalwareScanner;
use Modules\Security\Filament\Widgets\SecurityTrends;
use Modules\Security\Http\Middleware\RequestFirewall;
use Modules\Security\Http\Middleware\SecureHeadersMiddleware;
use Modules\Security\Http\Middleware\TrustConfiguredProxies;
use Modules\Security\Input\SafeHtml;
use Modules\Security\Input\SafeUrl;
use Modules\Security\Input\UploadGuard;
use Modules\Security\Models\ImpersonationSession;
use Modules\Security\Models\SecurityEvent;
use Modules\Security\Services\ImpersonationService;
use Modules\Security\Services\QuarantineRetention;
use Modules\Security\Services\SecurityAccess;
use Modules\Security\Services\SecurityRecorder;
use Modules\Security\Services\SensitiveAudit;
use RuntimeException;
use Spatie\Permission\Models\Permission;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\TestRecordSeeder;
use Tests\TestCase;

class SecurityBoundaryTest extends TestCase
{
    use TenantTestFixtures;

    public function test_security_headers_allow_effective_s3_upload_and_preview_origins_without_script_access(): void
    {
        config(['security.asset_origins' => [], 'security.csp_report_only' => false]);
        foreach ([true => 'https://s3.ap-south-1.amazonaws.com', false => 'https://upload-fixture.s3.ap-south-1.amazonaws.com'] as $pathStyle => $origin) {
            config(['filesystems.disks' => ['uploads' => [
                'driver' => 's3',
                'region' => 'ap-south-1',
                'bucket' => 'upload-fixture',
                'use_path_style_endpoint' => (bool) $pathStyle,
                'key' => 'not-used',
                'secret' => 'not-used',
                'root' => 'tenant_fixture',
            ]]]);
            $response = app(SecureHeadersMiddleware::class)->handle(Request::create('/upload-form'), fn () => response('form'));
            $policy = $response->headers->get('Content-Security-Policy');
            $directives = collect(explode('; ', $policy))->keyBy(fn (string $directive): string => explode(' ', $directive)[0]);
            self::assertContains($origin, explode(' ', $directives['connect-src']));
            self::assertContains($origin, explode(' ', $directives['img-src']));
            self::assertNotContains($origin, explode(' ', $directives['script-src']));
            self::assertStringNotContainsString('rustfs.test', $policy);
            self::assertStringNotContainsString('not-used', $policy);
            self::assertStringNotContainsString('tenant_fixture', $policy);
            self::assertStringNotContainsString('*.amazonaws.com', $policy);
        }
    }

    public function test_storage_origins_follow_configuration_changes_and_preserve_stricter_route_policies(): void
    {
        config([
            'security.asset_origins' => [],
            'security.csp_report_only' => false,
            'filesystems.disks' => ['uploads' => [
                'driver' => 's3',
                'region' => 'us-east-1',
                'bucket' => 'fixture',
                'endpoint' => 'https://objects.example.test:9443',
                'use_path_style_endpoint' => true,
                'url' => 'https://cdn.example.test/fixture',
                'temporary_url' => 'https://uploads.example.test/private?token=not-for-headers',
            ]],
        ]);
        $middleware = app(SecureHeadersMiddleware::class);
        $response = $middleware->handle(Request::create('/upload-form'), fn () => response('form', 200, ['Content-Security-Policy' => "default-src 'none'"]));
        $policies = $response->headers->all('Content-Security-Policy');
        self::assertContains("default-src 'none'", $policies);
        $policy = implode('; ', $policies);
        foreach (['https://objects.example.test:9443', 'https://cdn.example.test', 'https://uploads.example.test'] as $origin) {
            self::assertStringContainsString($origin, $policy);
        }
        self::assertStringNotContainsString('not-for-headers', $policy);
        config(['filesystems.disks' => ['local' => ['driver' => 'local']]]);
        $policy = $middleware->handle(Request::create('/upload-form'), fn () => response('form'))->headers->get('Content-Security-Policy');
        self::assertStringNotContainsString('objects.example.test', $policy);
        self::assertStringNotContainsString('cdn.example.test', $policy);
    }

    public function test_nested_encoded_and_financial_secrets_are_redacted_without_losing_correlation(): void
    {
        $input = [
            'correlation_id' => 'req-123',
            'nested' => [
                'smtp_password' => 'PRIVATE',
                'salary' => '12345',
                'safe' => 'ready',
            ],
            'encoded' => base64_encode('{"token":"PRIVATE","state":"ready"}'),
            'json' => '{"authorization":"Bearer PRIVATE"}',
            'api%5Fkey' => 'PRIVATE',
        ];
        $safe = app(Redactor::class)->redact($input);
        self::assertSame('req-123', $safe['correlation_id']);
        self::assertSame('ready', $safe['nested']['safe']);
        self::assertStringNotContainsString('PRIVATE', json_encode($safe));
        self::assertStringNotContainsString('12345', json_encode($safe));
        self::assertSame('[redacted]', $safe['encoded']['token']);
    }

    public function test_executable_html_urls_and_filename_content_are_rejected(): void
    {
        self::assertSame('#', SafeUrl::resolve('java%73cript:alert(1)'));
        $html = SafeHtml::clean('<p onclick="x()">Keep</p><script>alert(1)</script><a href="javascript:x()">Link</a>');
        self::assertStringNotContainsString('onclick', $html);
        self::assertStringNotContainsString('<script', $html);
        self::assertStringContainsString('Keep', $html);
        $this->expectException(ValidationException::class);
        app(UploadGuard::class)->validate(UploadedFile::fake()->createWithContent('contract.php.pdf', '<?php die();'));
    }

    public function test_parenthesized_policy_filenames_still_require_a_clean_content_scan(): void
    {
        config(['security.scanner.enabled' => true]);
        $scanner = $this->mock(MalwareScanner::class);
        $scanner->shouldReceive('clean')->once()->andReturnTrue();
        $pdf = UploadedFile::fake()->createWithContent('110322623380149924 (1).pdf', "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF");
        self::assertMatchesRegularExpression('/^[0-9a-f-]{36}\\.pdf$/', app(UploadGuard::class)->validate($pdf));
    }

    public function test_scanner_failure_quarantines_private_pdf_and_images_use_safe_names(): void
    {
        config(['security.scanner.enabled' => true]);
        Storage::fake('local');
        $image = UploadedFile::fake()->image('photo.png');
        $name = app(UploadGuard::class)->validate($image, true);
        self::assertMatchesRegularExpression('/^[0-9a-f-]{36}\.png$/', $name);

        try {
            app(UploadGuard::class)->validate(UploadedFile::fake()
                ->createWithContent('document.pdf', "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF"));
            self::fail('Missing scanner accepted.');
        } catch (ValidationException) {
            self::assertCount(1, Storage::disk('local')->allFiles('security/quarantine/central'));
        }
    }

    public function test_proxy_spoof_login_throttle_and_hosts_are_separate(): void
    {
        config([
            'security.login_attempts' => 2,
            'security.trusted_proxies' => [],
        ]);
        $firewall = app(RequestFirewall::class);
        $proxy = app(TrustConfiguredProxies::class);
        $make = fn (string $host) => Request::create('https://' . $host . '/login', 'POST', [], [], [], [
            'REMOTE_ADDR' => '203.0.113.20',
            'HTTP_X_FORWARDED_FOR' => '127.0.0.1',
        ]);
        $next = fn () => response('allowed');
        $request = $make('one.example.test');
        $proxy->handle($request, $next);
        self::assertSame('203.0.113.20', $request->ip());
        self::assertSame(200, $firewall->handle($make('one.example.test'), $next)->getStatusCode());
        self::assertThat($firewall->handle($make('one.example.test'), $next)->getStatusCode(), self::identicalTo(200));
        self::assertSame(429, $firewall->handle($make('one.example.test'), $next)->getStatusCode());
        self::assertSame(200, $firewall->handle($make('two.example.test'), $next)->getStatusCode());
        config(['firewall.cache_store' => 'missing']);
        self::assertSame(503, $firewall->handle($make('three.example.test'), $next)->getStatusCode());
    }

    public function test_security_disabled_health_reports_failure_and_protected_queries_deny(): void
    {
        config(['security.enabled' => false]);
        $this->get('/security/health')
            ->assertStatus(503)
            ->assertJsonPath('ready', false)
            ->assertJsonPath('checks.enabled', false);
        self::assertSame(503, app(RequestFirewall::class)->handle(Request::create('/login'), fn () => response('unsafe'))
            ->getStatusCode());
        $this->expectException(HttpException::class);
        app(SecurityAccess::class)->query();
    }

    public function test_public_security_health_endpoint_is_rate_limited(): void
    {
        $route = app('router')->getRoutes()->getByName('security.health');
        self::assertNotNull($route);
        self::assertContains('throttle:30,1', $route->gatherMiddleware());
    }

    public function test_sensitive_audit_is_central_after_commit_and_model_is_immutable(): void
    {
        tenancy()->initialize($this->phaseTenant('Audit'));
        $actor = TenantUser::first();
        $this->actingAs($actor, 'tenant');
        $audit = app(SensitiveAudit::class);
        $before = SecurityEvent::count();
        DB::connection('tenant')
            ->transaction(function () use ($actor, $audit, $before): void {
                $receipt = $audit->before('role.assignment', $actor, ['password' => 'PRIVATE']);
                $audit->completed('role.assignment', $actor, $receipt);
                self::assertSame($before + 1, SecurityEvent::count());
            });
        self::assertSame($before + 2, SecurityEvent::count());
        $event = SecurityEvent::latest('id')->first();
        self::assertSame((string) tenant()->id, $event->tenant_key);
        self::assertStringNotContainsString('PRIVATE', json_encode($event->properties));
        $this->expectException(AuthorizationException::class);
        $event->update(['event_type' => 'forged']);
    }

    public function test_impersonation_requires_reason_and_records_one_time_start_end(): void
    {
        $tenant = $this->phaseTenant('Impersonate');
        $operator = TestRecordSeeder::create(CentralUser::class, []);
        $operator->givePermissionTo(Permission::findOrCreate('impersonate_tenant', 'web'));
        $this->actingAs($operator, 'web');
        $service = app(ImpersonationService::class);

        try {
            $service->issue((string) $tenant->id, '1', 'https://impersonate.example.test/tenant', '');
            self::fail('Empty reason accepted.');
        } catch (ValidationException) {
        }
        $token = $service->issue((string) $tenant->id, '1', 'https://impersonate.example.test/tenant', 'Investigate support request');
        tenancy()->initialize($tenant);
        $request = Request::create('https://impersonate.example.test/impersonate/' . $token);
        $request->setLaravelSession(app('session')->driver());
        app()->instance('request', $request);
        $lease = ImpersonationSession::first();
        self::assertSame((string) $tenant->id, app(ContextProvider::class)->current()->tenantId);
        self::assertGreaterThan(now()->timestamp, (int) $lease->expires_epoch, 'Unexpired lease independent of tenant timezone');
        self::assertTrue(app(ImpersonationBroker::class)->authorized($lease->actor_key, $lease->tenant_key, $lease->subject_key, $lease->redirect_url), 'Current operator permission and target');
        self::assertSame('https://impersonate.example.test/tenant', $service->redeem($token, $request)
            ->getTargetUrl());
        $service->end($request);
        self::assertSame(3, SecurityEvent::where('event_type', 'like', 'impersonation.%')->count());
        self::assertNull($request->session()->get('security.impersonation'));
        $this->expectException(HttpException::class);
        $service->redeem($token, $request);
    }

    public function test_widget_direct_hydration_query_and_drill_down_reauthorize_after_revocation(): void
    {
        tenancy()->initialize($this->phaseTenant('Widget'));
        $actor = TestRecordSeeder::create(TenantUser::class, []);

        foreach ([
            'view_security_events',
            'widget_SecurityTrends',
        ] as $ability) {
            $actor->givePermissionTo(Permission::findOrCreate($ability, 'tenant'));
        }
        $this->actingAs($actor, 'tenant');
        $before = app(SecurityAccess::class)->query()->count();
        $event = app(SecurityRecorder::class)->record('security.health');
        $other = app(SecurityRecorder::class)->record('security.health', tenantKey: 'other-tenant');
        self::assertSame($before + 1, app(SecurityAccess::class)->query()->count());
        self::assertFalse(app(SecurityAccess::class)->query()->whereKey($other->id)->exists());
        $widget = Livewire::test(SecurityTrends::class)->assertOk();
        $widget->call('drillDown', $event->id)->assertOk();
        $actor->revokePermissionTo('widget_SecurityTrends');
        $widget->call('$refresh')->assertForbidden();
        self::assertFalse(SecurityTrends::canView());
    }

    public function test_sensitive_rollback_emits_no_completion_and_unavailable_audit_prevents_mutation(): void
    {
        tenancy()->initialize($this->phaseTenant('AuditFailure'));
        $actor = TenantUser::first();
        $this->actingAs($actor, 'tenant');
        $audit = app(SensitiveAudit::class);
        $completed = SecurityEvent::where('event_type', 'role.assignment.completed')->count();

        try {
            $actor->getConnection()
                ->transaction(function () use ($actor, $audit): void {
                    $receipt = $audit->before('role.assignment', $actor);
                    $audit->completed('role.assignment', $actor, $receipt);

                    throw new RuntimeException('Rollback');
                });
        } catch (RuntimeException) {
        }
        self::assertSame($completed, SecurityEvent::where('event_type', 'role.assignment.completed')->count());
        $name = $actor->name;
        config(['security.enabled' => false]);

        try {
            $audit->before('password.change', $actor);
            $actor->update(['name' => 'Forbidden']);
            self::fail('Unavailable security audit accepted.');
        } catch (LogicException) {
            self::assertSame($name, $actor->fresh()->name);
        }
    }

    public function test_scoped_retention_dry_run_protects_sensitive_audit_and_other_tenants(): void
    {
        $actor = TestRecordSeeder::create(CentralUser::class, []);

        foreach ([
            'manage_security_retention',
            'view_all_security_events',
        ] as $ability) {
            $actor->givePermissionTo(Permission::findOrCreate($ability, 'web'));
        }
        $this->actingAs($actor, 'web');
        $event = app(SecurityRecorder::class)->record('firewall.rejected');
        $critical = app(SecurityRecorder::class)->record('role.assignment.attempt');
        $other = app(SecurityRecorder::class)->record('firewall.rejected', tenantKey: 'other-tenant');
        DB::connection(config('tenancy.database.central_connection'))
            ->table('security_events')
            ->whereIn('id', [
                $event->id,
                $critical->id,
                $other->id,
            ])
            ->update(['created_at' => now()->subDays(100)]);
        $before = SecurityEvent::count();
        self::assertSame(0, Artisan::call('security:prune'));
        self::assertSame($before, SecurityEvent::count());
        self::assertSame(0, Artisan::call('security:prune', [
            '--execute' => true,
            '--reason' => 'Reviewed operational event retention',
            '--limit' => '1',
        ]));
        self::assertFalse(SecurityEvent::whereKey($event->id)->exists());
        self::assertTrue(SecurityEvent::whereKey($critical->id)->exists());
        self::assertTrue(SecurityEvent::whereKey($other->id)->exists());
    }

    public function test_quarantine_retention_preserves_recent_other_scope_and_unrecognized_objects(): void
    {
        $actor = TestRecordSeeder::create(CentralUser::class, []);
        $actor->givePermissionTo(Permission::findOrCreate('manage_security_retention', 'web'));
        $this->actingAs($actor, 'web');
        Storage::fake('local');
        config(['filesystems.default' => 'local', 'security.quarantine_retention_days' => 7]);
        $old = 'security/quarantine/central/' . Str::uuid() . '.quarantine';
        $recent = 'security/quarantine/central/' . Str::uuid() . '.quarantine';
        $other = 'security/quarantine/other/' . Str::uuid() . '.quarantine';
        $protected = 'security/quarantine/central/review-receipt.txt';

        foreach ([$old, $recent, $other, $protected] as $path) {
            Storage::disk('local')->put($path, 'fixture');

            if ($path !== $recent) {
                touch(Storage::disk('local')->path($path), now()->subDays(8)->getTimestamp());
            }
        }
        $retention = app(QuarantineRetention::class);
        self::assertSame(1, $retention->preview()['eligible_in_scan']);
        self::assertTrue(Storage::disk('local')->exists($old));
        $result = $retention->execute('Reviewed isolated quarantine expiry', 1);
        self::assertSame(1, $result['deleted']);
        self::assertSame(0, $result['failed']);
        self::assertFalse(Storage::disk('local')->exists($old));

        foreach ([$recent, $other, $protected] as $path) {
            self::assertTrue(Storage::disk('local')->exists($path));
        }
    }

    public function test_critical_notifications_are_idempotent_and_target_authorized_operators(): void
    {
        $operator = TestRecordSeeder::create(CentralUser::class, []);
        $ordinary = TestRecordSeeder::create(CentralUser::class, []);
        $operator->givePermissionTo(Permission::findOrCreate('view_all_security_events', 'web'));
        $event = app(SecurityRecorder::class)->record('suspicious.activity', receipt: 'critical-idempotency');
        app(SecurityRecorder::class)->record('suspicious.activity', receipt: 'critical-idempotency');
        self::assertSame(1, DB::table('notifications')
            ->where('notifiable_id', $operator->id)
            ->where('notifiable_type', $operator->getMorphClass())
            ->where('data->security_event_id', $event->id)
            ->count());
        self::assertSame(0, DB::table('notifications')
            ->where('notifiable_id', $ordinary->id)
            ->where('notifiable_type', $ordinary->getMorphClass())
            ->where('data->security_event_id', $event->id)
            ->count());
        self::assertSame(1, SecurityEvent::where('receipt_key', 'critical-idempotency')->count());
    }
}
