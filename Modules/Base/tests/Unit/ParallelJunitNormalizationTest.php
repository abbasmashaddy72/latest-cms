<?php

declare(strict_types=1);

namespace Modules\Base\Tests\Unit;

use DOMDocument;
use DOMXPath;
use PHPUnit\Framework\TestCase;
use Tests\Support\ParallelJunitNormalizer;

class ParallelJunitNormalizationTest extends TestCase
{
    public function test_functional_tasks_preserve_every_pass_failure_error_and_dataset(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'junit-normalization-');
        $xml = '<testsuites>';

        foreach (['pass', 'failure', 'error', 'skipped'] as $index => $outcome) {
            $xml .= '<testsuite name="Insure360" tests="1" assertions="2" time="0.5" failures="' . (int) ($outcome === 'failure') . '" errors="' . (int) ($outcome === 'error') . '" skipped="' . (int) ($outcome === 'skipped') . '"><testsuite name="Workflow" tests="1" assertions="2" time="0.5"><testcase name="case dataset ' . $index . '">' . ($outcome === 'pass' ? '' : '<' . $outcome . '>Evidence ' . $index . '</' . $outcome . '>') . '</testcase></testsuite></testsuite>';
        }

        file_put_contents($path, $xml . '</testsuites>');

        try {
            ParallelJunitNormalizer::normalize($path);
            $document = new DOMDocument;
            self::assertTrue($document->load($path));
            $xpath = new DOMXPath($document);
            self::assertSame(1, $xpath->query('/testsuites/testsuite')->length);
            self::assertSame(1, $xpath->query('/testsuites/testsuite/testsuite')->length);
            self::assertSame(4, $xpath->query('//testcase')->length);
            self::assertSame('8', $xpath->evaluate('string(/testsuites/testsuite/@assertions)'));
            self::assertSame('2', $xpath->evaluate('string(/testsuites/testsuite/@time)'));

            foreach (['failure', 'error', 'skipped'] as $outcome) {
                self::assertSame(1, $xpath->query('//testcase/' . $outcome)->length);
            }

            $normalized = file_get_contents($path);
            ParallelJunitNormalizer::normalize($path);
            self::assertSame($normalized, file_get_contents($path));
        } finally {
            unlink($path);
        }
    }
}
