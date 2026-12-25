<?php

declare(strict_types=1);

namespace Modules\Base\Contracts;

interface DiagnosticSink
{
    public function write(string $severity, array $record): void;
}
