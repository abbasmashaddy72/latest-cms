<?php

declare(strict_types=1);

namespace Modules\Base\Tests\Feature;

use Illuminate\Filesystem\Filesystem;
use Modules\Base\Geography\GeographySchema;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class GeographyArtifactTest extends TestCase
{
    public static function installerScenarios(): array
    {
        return [
            'pointer downloads without Git LFS' => ['download', true],
            'valid existing database avoids network' => ['existing', true],
            'missing database downloads safely' => ['missing', true],
            'invalid gzip preserves pointer' => ['invalid_gzip', false],
            'missing required table preserves pointer' => ['missing_table', false],
            'verified cache avoids network' => ['cache', true],
            'corrupt cache is rehydrated' => ['corrupt_cache', true],
            'download failure preserves pointer' => ['download_failure', false],
            'checksum mismatch preserves pointer' => ['wrong_digest', false],
            'corrupt real database is preserved' => ['corrupt_existing', false],
            'repair replaces a corrupt existing database' => ['repair_existing', true],
            'failed repair preserves the existing database' => ['repair_failure', false],
        ];
    }

    public function test_read_only_release_artifact_checks_all_tables_and_pinned_digest_without_writes(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'release-geography-');

        try {
            $pdo = new PDO('sqlite:' . $path);
            foreach (GeographySchema::TABLES as $table) {
                $pdo->exec('CREATE TABLE "' . $table . '" (id INTEGER PRIMARY KEY)');
                $pdo->exec('INSERT INTO "' . $table . '" VALUES (1)');
            }
            $pdo = null;
            chmod($path, 0444);
            $digest = hash_file('sha256', $path);
            self::assertSame(array_fill_keys(GeographySchema::TABLES, 1), GeographySchema::validateFile($path, $digest));
            self::assertSame($digest, hash_file('sha256', $path));

            try {
                GeographySchema::validateFile($path, str_repeat('0', 64));
                self::fail('A changed artifact passed its release checksum.');
            } catch (RuntimeException $exception) {
                self::assertStringContainsString('SHA-256', $exception->getMessage());
            }
        } finally {
            chmod($path, 0600);
            unlink($path);
        }
    }

    #[DataProvider('installerScenarios')]
    public function test_installer_only_publishes_verified_snapshots(string $scenario, bool $success): void
    {
        $root = sys_get_temp_dir() . '/geography-install-' . bin2hex(random_bytes(8));
        $files = new Filesystem;
        $files->makeDirectory($root . '/scripts/database', 0755, true);
        $files->makeDirectory($root . '/Modules/Base/database/geography', 0755, true);
        $files->makeDirectory($root . '/bin');
        $files->makeDirectory($root . '/cache');
        $snapshot = $root . '/Modules/Base/database/geography/world.sqlite3';
        $fixture = $root . '/fixture.sqlite3';
        $pdo = new PDO('sqlite:' . $fixture);
        foreach (GeographySchema::TABLES as $table) {
            if ($scenario === 'missing_table' && $table === 'postcodes') {
                continue;
            }
            $pdo->exec('CREATE TABLE "' . $table . '" (id INTEGER PRIMARY KEY)');
            $pdo->exec('INSERT INTO "' . $table . '" VALUES (1)');
        }
        $pdo = null;
        $digest = hash_file('sha256', $fixture);
        $pointer = "version https://git-lfs.github.com/spec/v1\noid sha256:$digest\nsize " . filesize($fixture) . "\n";
        $original = in_array($scenario, ['corrupt_existing', 'repair_existing', 'repair_failure'], true) ? 'broken database' : $pointer;
        file_put_contents($snapshot, $original);
        if ($scenario === 'existing') {
            $files->copy($fixture, $snapshot);
        }
        if ($scenario === 'missing') {
            unlink($snapshot);
        }
        file_put_contents($snapshot . '.sha256', $digest . "\n");
        $files->copy(base_path('Modules/Base/database/geography/world.sqlite3.source.txt'), $snapshot . '.source.txt');
        $files->copy(base_path('scripts/database/check-geography-sqlite.php'), $root . '/scripts/database/check-geography-sqlite.php');
        symlink(base_path('vendor'), $root . '/vendor');
        $archive = gzencode((string) file_get_contents($fixture));
        if ($scenario === 'invalid_gzip') {
            $archive = 'not a gzip archive';
        }
        file_put_contents($root . '/archive.gz', $scenario === 'wrong_digest' ? gzencode(file_get_contents($fixture) . 'tampered') : $archive);
        file_put_contents($root . '/bin/curl', <<<'SH'
#!/bin/sh
printf called >> "$TEST_INSTALL_ROOT/network-calls"
if [ "$TEST_DOWNLOAD_FAIL" = 1 ]; then exit 22; fi
while [ "$#" -gt 0 ]; do
    if [ "$1" = --output ]; then cp "$TEST_INSTALL_ROOT/archive.gz" "$2"; exit; fi
    shift
done
exit 2
SH);
        chmod($root . '/bin/curl', 0755);
        if ($scenario === 'cache') {
            $files->copy($fixture, $root . '/cache/' . $digest . '.sqlite3');
        }
        if ($scenario === 'corrupt_cache') {
            file_put_contents($root . '/cache/' . $digest . '.sqlite3', 'corrupt cache');
        }
        $repairOptions = in_array($scenario, ['repair_existing', 'repair_failure'], true) ? ['--repair'] : [];
        $process = new Process([
            'sh',
            base_path('scripts/database/install-geography-world-sqlite.sh'),
            ...$repairOptions,
            $root,
            $root . '/cache',
        ], base_path(), [
            'FORGE_PHP' => PHP_BINARY,
            'PATH' => $root . '/bin:' . getenv('PATH'),
            'TEST_INSTALL_ROOT' => $root,
            'TEST_DOWNLOAD_FAIL' => in_array($scenario, ['download_failure', 'repair_failure'], true) ? '1' : '0',
        ]);

        try {
            $process->mustRun();
            self::assertTrue($success, $process->getOutput());
            self::assertSame($digest, hash_file('sha256', $snapshot));
            self::assertSame($digest, hash_file('sha256', $root . '/cache/' . $digest . '.sqlite3'));
            $networkCalled = is_file($root . '/network-calls');
            self::assertSame(! in_array($scenario, ['cache', 'existing'], true), $networkCalled);
            $process->mustRun();
            self::assertSame($networkCalled ? 'called' : false, $networkCalled ? file_get_contents($root . '/network-calls') : is_file($root . '/network-calls'));
        } catch (ProcessFailedException $exception) {
            self::assertFalse($success, $exception->getMessage());
            self::assertSame($original, file_get_contents($snapshot));
            self::assertStringNotContainsString('not found', $exception->getMessage());
            if ($scenario === 'wrong_digest') {
                self::assertStringContainsString('SHA-256', $exception->getMessage());
            }
            self::assertSame($scenario !== 'corrupt_existing', is_file($root . '/network-calls'));
        } finally {
            self::assertSame([], glob(dirname($snapshot) . '/.geography-install.*'));
            $files->deleteDirectory($root);
        }
    }
}
