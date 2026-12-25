<?php

declare(strict_types=1);

namespace Modules\Security\Tests\Unit;

use Modules\Security\Input\ClamAvScanner;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

class ClamAvScannerFreshnessTest extends TestCase
{
    private string $databaseDirectory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->databaseDirectory = sys_get_temp_dir() . '/insure360-clamav-test-' . bin2hex(random_bytes(8));
        mkdir($this->databaseDirectory, 0700);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->databaseDirectory . '/*') ?: [] as $file) {
            unlink($file);
        }

        rmdir($this->databaseDirectory);
        parent::tearDown();
    }

    public function test_missing_daily_database_is_rejected(): void
    {
        self::assertSame('scanner_definitions_missing', $this->check(1800000000));
    }

    public function test_fresh_daily_is_accepted_even_when_main_is_old(): void
    {
        $now = 1800000000;
        $this->writeHeader('daily.cvd', 28156, $now - 3600);
        $this->writeHeader('main.cvd', 63, $now - 365 * 86400);
        $this->writeHeader('bytecode.cvd', 339, $now - 365 * 86400);

        self::assertNull($this->check($now));
    }

    public function test_stale_daily_is_rejected(): void
    {
        $now = 1800000000;
        $this->writeHeader('daily.cvd', 28156, $now - 8 * 86400);

        self::assertSame('scanner_definitions_stale', $this->check($now));
    }

    public function test_newer_daily_cld_takes_precedence(): void
    {
        $now = 1800000000;
        $this->writeHeader('daily.cvd', 28155, $now - 8 * 86400);
        $this->writeHeader('daily.cld', 28156, $now - 3600);

        self::assertNull($this->check($now));
    }

    public function test_invalid_database_header_is_rejected(): void
    {
        file_put_contents($this->databaseDirectory . '/daily.cvd', 'not a ClamAV database');

        self::assertSame('scanner_definitions_invalid', $this->check(1800000000));
    }

    public function test_database_timestamp_in_the_future_is_rejected(): void
    {
        $now = 1800000000;
        $this->writeHeader('daily.cvd', 28156, $now + 7200);

        self::assertSame('scanner_definitions_invalid', $this->check($now));
    }

    private function check(int $now): ?string
    {
        return (new ReflectionMethod(ClamAvScanner::class, 'dailyDatabaseFailure'))
            ->invoke(new ClamAvScanner, $this->databaseDirectory, 7, $now);
    }

    private function writeHeader(string $filename, int $version, int $timestamp): void
    {
        $header = sprintf(
            'ClamAV-VDB:17 Oct 2026 06-25 +0000:%d:355765:90:placeholder:signature:builder:%d',
            $version,
            $timestamp,
        );

        file_put_contents($this->databaseDirectory . '/' . $filename, str_pad($header, 512, ' '));
    }
}
