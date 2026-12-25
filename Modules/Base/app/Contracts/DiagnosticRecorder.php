<?php

declare(strict_types=1);

namespace Modules\Base\Contracts;

use Closure;
use Modules\Base\DTOs\ExecutionContext;

interface DiagnosticRecorder
{
    /** The payload is evaluated only after the category has been enabled. */
    public function record(string $module, string $category, string $operation, ExecutionContext $context, Closure $payload, string $severity = 'debug'): bool;

    /** Required errors use an independent policy; never route them through optional record(). */
    public function error(string $module, string $operation, ExecutionContext $context, array $safeDetails = []): void;
}
