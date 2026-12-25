<?php

declare(strict_types=1);

namespace Modules\Developer\Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Modules\Base\Contracts\AuditEmitter;
use Modules\Base\DTOs\AuditRecord;
use Modules\Developer\Services\DiagnosticConfiguration;
use Modules\IAM\Models\CentralUser;
use RuntimeException;
use Spatie\Permission\Models\Permission;
use Tests\Support\TestRecordSeeder;
use Tests\TestCase;

class DiagnosticConfigurationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        self::assertSame('testing', app()->environment());
        self::assertSame(':memory:', config('database.connections.sqlite.database'));
        config([
            'activitylog.enabled' => false,
            'developer.runtime_diagnostics_allowed' => true,
            'cache.default' => 'array',
            'diagnostics.enabled' => false,
            'diagnostics.modules.developer.categories.performance' => false,
        ]);
        self::assertSame(0, Artisan::call('migrate', ['--force' => true]));
        $actor = TestRecordSeeder::create(CentralUser::class, []);
        $actor->givePermissionTo(Permission::findOrCreate('manage_developer_diagnostics', 'web'));
        $this->actingAs($actor, 'web');
    }

    public function test_audit_failure_prevents_optional_enablement(): void
    {
        $this->app->instance(AuditEmitter::class, new class implements AuditEmitter
        {
            public function emit(AuditRecord $record): void
            {
                throw new RuntimeException('Required audit fixture unavailable.');
            }
        });

        try {
            app(DiagnosticConfiguration::class)->change(true, 'developer', 'performance', 15, 'Reviewed temporary policy fixture');
            self::fail('Missing audit allowed a policy change.');
        } catch (RuntimeException) {
            self::assertFalse(app(DiagnosticConfiguration::class)->effective()['enabled']);
            self::assertNull(Cache::store('array')->get('developer:diagnostic-override:v2'));
        }
    }

    public function test_override_is_bounded_audited_and_expiry_restores_deployment_default(): void
    {
        $audit = new class implements AuditEmitter
        {
            public array $operations = [];

            public function emit(AuditRecord $record): void
            {
                $this->operations[] = $record->operation;
            }
        };
        $this->app->instance(AuditEmitter::class, $audit);
        $service = app(DiagnosticConfiguration::class);
        $result = $service->change(true, 'developer', 'performance', 15, 'Reviewed temporary policy fixture');
        self::assertFalse($service->effective()['enabled']);
        self::assertTrue($service->effective()['modules']['developer']['categories']['performance']);
        self::assertSame(['diagnostics_override_requested', 'diagnostics_override_saved'], $audit->operations);
        Cache::store('array')->put('developer:diagnostic-override:v2', [...$result, 'expires_at' => time() - 1], 60);
        $this->app->forgetInstance(DiagnosticConfiguration::class);
        self::assertFalse(app(DiagnosticConfiguration::class)->effective()['modules']['developer']['categories']['performance']);
    }
}
