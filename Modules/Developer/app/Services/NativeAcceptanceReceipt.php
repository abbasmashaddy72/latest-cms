<?php

declare(strict_types=1);

namespace Modules\Developer\Services;

use DOMDocument;
use DOMElement;
use DOMXPath;
use RuntimeException;

class NativeAcceptanceReceipt
{
    public function summarize(string $xml, int $exitCode, string $beforeHash, string $afterHash): array
    {
        if (strlen($xml) > 4 * 1024 * 1024 || stripos($xml, '<!DOCTYPE') !== false || stripos($xml, '<!ENTITY') !== false) {
            throw new RuntimeException('Native receipt must be bounded JUnit without external declarations.');
        }

        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);

        try {
            if (! $document->loadXML($xml, LIBXML_NONET)) {
                throw new RuntimeException('Native runner did not produce valid JUnit.');
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        $xpath = new DOMXPath($document);
        $cases = [];
        $assertions = 0;
        $unsuccessful = 0;

        foreach ($xpath->query('//testcase') as $case) {
            if (! $case instanceof DOMElement) {
                throw new RuntimeException('Native JUnit test cases must be elements.');
            }

            $count = filter_var($case->getAttribute('assertions'), FILTER_VALIDATE_INT);

            if ($count === false || $count < 0 || $case->getAttribute('class') === '' || $case->getAttribute('name') === '') {
                throw new RuntimeException('Native JUnit contains an invalid test identity or assertion count.');
            }

            $passed = $case->childNodes->length === 0;
            $assertions += $count;
            $unsuccessful += $passed ? 0 : 1;
            $cases[] = [
                'class' => $case->getAttribute('class'),
                'name' => $case->getAttribute('name'),
                'file' => $case->getAttribute('file'),
                'assertions' => $count,
                'status' => $passed ? 'passed' : 'failed_or_skipped',
            ];
        }

        $total = $xpath->query('/testsuites/testsuite')->item(0);

        if (! $total instanceof DOMElement || count($cases) < 1 || $assertions < 1 || (int) $total->getAttribute('tests') !== count($cases) || (int) $total->getAttribute('assertions') !== $assertions) {
            throw new RuntimeException('Native JUnit totals do not reconcile with its test cases.');
        }

        return [
            'status' => $exitCode === 0 && $unsuccessful === 0 && hash_equals($beforeHash, $afterHash) ? 'passed' : 'failed',
            'exit_code' => $exitCode,
            'tests' => count($cases),
            'assertions' => $assertions,
            'unsuccessful' => $unsuccessful,
            'source_unchanged' => hash_equals($beforeHash, $afterHash),
            'cases' => $cases,
        ];
    }
}
