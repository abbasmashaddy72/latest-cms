<?php

declare(strict_types=1);

namespace Modules\Base\Diagnostics;

use Modules\Base\Contracts\DiagnosticSink;
use Psr\Log\LoggerInterface;

readonly class LogDiagnosticSink implements DiagnosticSink
{
    public function __construct(private LoggerInterface $logger) {}

    public function write(string $severity, array $record): void
    {
        $this->logger->log($severity, 'Module diagnostic', $record);
    }
}
