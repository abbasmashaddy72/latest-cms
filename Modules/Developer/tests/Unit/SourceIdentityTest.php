<?php

declare(strict_types=1);

namespace Modules\Developer\Tests\Unit;

use Illuminate\Filesystem\Filesystem;
use Modules\Developer\Services\SourceIdentity;
use PHPUnit\Framework\TestCase;

class SourceIdentityTest extends TestCase
{
    public function test_runtime_sqlite_and_journals_do_not_change_the_portable_source_identity(): void
    {
        $files = new Filesystem;
        $root = sys_get_temp_dir() . '/insure360-source-' . bin2hex(random_bytes(16));
        $files->ensureDirectoryExists($root . '/database/migrations');
        $files->put($root . '/database/migrations/fixture.php', '<?php // Owned schema');
        $identity = new SourceIdentity;

        try {
            $before = $identity->hash($root);

            foreach (['database.sqlite', 'geography.sqlite-wal', 'tenant_fixture_db', 'tenant_fixture_db-journal'] as $name) {
                $files->put($root . '/database/' . $name, 'Disposable database bytes');
            }

            $files->ensureDirectoryExists($root . '/Modules/Base/database');
            $files->put($root . '/Modules/Base/database/world.sqlite3', 'Bundled geography snapshot');
            self::assertSame($before, $identity->hash($root));

            $files->put($root . '/database/migrations/fixture.php', '<?php // Changed owned schema');
            self::assertNotSame($before, $identity->hash($root));
            $schema = $identity->hash($root);
            $files->put($root . '/database/reference.json', '{"owned":"reference data"}');
            self::assertNotSame($schema, $identity->hash($root));
            $beforeWorkerConfiguration = $identity->hash($root);
            $files->put($root . '/phpunit.native.xml', '<phpunit><testsuites/></phpunit>');
            self::assertNotSame($beforeWorkerConfiguration, $identity->hash($root));
            $beforeBootstrap = $identity->hash($root);
            $files->ensureDirectoryExists($root . '/scripts');
            $files->put($root . '/scripts/bootstrap.sh', '#!/usr/bin/env bash');
            self::assertNotSame($beforeBootstrap, $identity->hash($root));
        } finally {
            $files->deleteDirectory($root);
        }
    }
}
