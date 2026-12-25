<?php

namespace Modules\Developer\Tests\Unit;

use Modules\Developer\Developer\Formatting\SourceFormatter;
use PHPUnit\Framework\TestCase;

class SourceFormattingTest extends TestCase
{
    public function test_chains_and_arrays_are_formatted_without_changing_literals_or_comments(): void
    {
        $source = <<<'PHP'
        <?php
        declare(strict_types=1);
        namespace Example;
        use Vendor\ExportColumn;
        // Keep this explanation.
        $value = ExportColumn::make('lead_number')->label('Client')->options(['a', 'b', 'c']);
        $text = "Keep\n\nblank lines in text";
        PHP;
        $formatted = (new SourceFormatter)->format($source);
        self::assertStringContainsString("ExportColumn::make('lead_number')\n    ->label('Client')\n    ->options([\n        'a',\n        'b',\n        'c',\n    ]);", $formatted);
        self::assertStringContainsString('declare(strict_types=1);', $formatted);
        self::assertStringContainsString('// Keep this explanation.', $formatted);
        self::assertStringContainsString('Keep\n\nblank lines in text', $formatted);
        self::assertSame($formatted, (new SourceFormatter)->format($formatted));
    }

    public function test_short_signatures_and_empty_arrays_remain_compact(): void
    {
        $formatted = (new SourceFormatter)
            ->format('<?php class Example { public function values(array $defaults = []): array { return $defaults; } public function clear(): void {} }');
        self::assertStringContainsString('public function values(array $defaults = []): array', $formatted);
        self::assertStringNotContainsString("return \$defaults;\n\n", $formatted);
        self::assertStringContainsString("    }\n\n    public function clear", $formatted);
    }
}
