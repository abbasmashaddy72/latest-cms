<?php

declare(strict_types=1);

namespace Modules\Developer\Developer\Formatting;

use LogicException;
use PhpParser\NodeDumper;
use PhpParser\ParserFactory;

class SourceFormatter
{
    public function format(string $source): string
    {
        $parser = (new ParserFactory)->createForNewestSupportedVersion();
        $nodes = $parser->parse($source) ?? [];
        $formatted = (new ProjectPrinter)
            ->prettyPrintFile($nodes) . "\n";
        $dumper = new NodeDumper;

        if ($dumper->dump($nodes) !== $dumper->dump($parser->parse($formatted) ?? [])) {
            throw new LogicException('Formatting changed PHP syntax. The source file was not written.');
        }

        return $formatted;
    }
}
