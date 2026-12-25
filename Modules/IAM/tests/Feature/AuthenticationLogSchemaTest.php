<?php

declare(strict_types=1);

namespace Modules\IAM\Tests\Feature;

use Illuminate\Support\Facades\Schema;
use Rappasoft\LaravelAuthenticationLog\Models\AuthenticationLog;
use Tests\TestCase;

class AuthenticationLogSchemaTest extends TestCase
{
    public function test_authentication_log_schema_supports_device_tracking_and_existing_records(): void
    {
        $table = config('authentication-log.table_name');

        if (! Schema::hasTable($table)) {
            (require base_path('Modules/IAM/database/migrations/2026_10_04_000010_create_authentication_log_table.php'))->up();
        }
        $existing = (new AuthenticationLog)
            ->setRawAttributes([
                'authenticatable_type' => 'central_user',
                'authenticatable_id' => 42,
                'ip_address' => '127.0.0.1',
                'login_successful' => true,
                'login_at' => now()->format('Y-m-d H:i:s'),
            ]);
        $existing->save();

        foreach (['device_id', 'device_name', 'is_trusted', 'last_activity_at', 'is_suspicious', 'suspicious_reason'] as $column) {
            self::assertTrue(Schema::hasColumn($table, $column), $column);
        }
        self::assertSame('127.0.0.1', $existing->fresh()->ip_address);
        self::assertFalse($existing->fresh()->is_trusted);
        self::assertSame(1, AuthenticationLog::query()->count());

        $existing->update([
            'device_id' => 'browser-regression-device',
            'device_name' => 'Disposable browser regression',
            'last_activity_at' => now(),
            'is_suspicious' => false,
        ]);
        self::assertSame($existing->getKey(), AuthenticationLog::query()
            ->fromDevice('browser-regression-device')
            ->successful()
            ->firstOrFail()
            ->getKey());
    }
}
