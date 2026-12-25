<?php

declare(strict_types=1);

namespace Modules\IAM\Tests\Unit;

use Modules\IAM\Console\SyncPermissionsAfterDatabaseCommand;
use PHPUnit\Framework\TestCase;

class SyncPermissionsAfterDatabaseCommandTest extends TestCase
{
    public function test_full_database_seeding_retains_permission_sync(): void
    {
        self::assertTrue(SyncPermissionsAfterDatabaseCommand::shouldSyncAfterSeed(null));
        self::assertTrue(SyncPermissionsAfterDatabaseCommand::shouldSyncAfterSeed('DatabaseSeeder'));
        self::assertTrue(SyncPermissionsAfterDatabaseCommand::shouldSyncAfterSeed('Database\\Seeders\\DatabaseSeeder'));
    }

    public function test_targeted_module_seeders_do_not_trigger_global_permission_sync(): void
    {
        self::assertFalse(SyncPermissionsAfterDatabaseCommand::shouldSyncAfterSeed('Modules\\Support\\Database\\Seeders\\SupportDatabaseSeeder'));
        self::assertFalse(SyncPermissionsAfterDatabaseCommand::shouldSyncAfterSeed('Modules\\IAM\\Database\\Seeders\\UserSeeder'));
    }
}
