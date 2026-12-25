<?php

declare(strict_types=1);

namespace Modules\Developer\Tests\Unit;

use Modules\Developer\Services\NativeAcceptanceReceipt;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class NativeAcceptanceReceiptTest extends TestCase
{
    public function test_only_successful_reconciled_unchanged_execution_passes(): void
    {
        $receipt = new NativeAcceptanceReceipt;
        $summary = $receipt->summarize($this->junit(), 0, 'same', 'same');
        self::assertSame('passed', $summary['status']);
        self::assertSame(1, $summary['tests']);
        self::assertSame(3, $summary['assertions']);

        foreach (['<failure/>', '<error/>', '<skipped/>'] as $child) {
            self::assertSame('failed', $receipt->summarize($this->junit($child), 0, 'same', 'same')['status']);
        }

        self::assertSame('failed', $receipt->summarize($this->junit(), 1, 'same', 'same')['status']);
        self::assertSame('failed', $receipt->summarize($this->junit(), 0, 'before', 'after')['status']);
    }

    public function test_totals_cannot_claim_missing_test_cases(): void
    {
        $this->expectException(RuntimeException::class);
        (new NativeAcceptanceReceipt)->summarize($this->junit(total: 2), 0, 'same', 'same');
    }

    public function test_untrusted_external_declarations_are_rejected(): void
    {
        $this->expectException(RuntimeException::class);
        (new NativeAcceptanceReceipt)->summarize('<!DOCTYPE testsuites SYSTEM "file:///etc/passwd">' . $this->junit(), 0, 'same', 'same');
    }

    public function test_malformed_xml_cannot_create_a_receipt(): void
    {
        $this->expectException(RuntimeException::class);
        (new NativeAcceptanceReceipt)->summarize('<invalid>', 0, 'same', 'same');
    }

    private function junit(string $child = '', int $total = 1): string
    {
        return '<testsuites><testsuite tests="' . $total . '" assertions="3"><testcase class="FixtureTest" name="test_fixture" file="fixture.php" assertions="3">' . $child . '</testcase></testsuite></testsuites>';
    }
}
