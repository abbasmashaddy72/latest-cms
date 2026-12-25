<?php

declare(strict_types=1);

namespace Modules\Base\Diagnostics;

use Illuminate\Log\Logger;
use Monolog\Logger as Monolog;

final class SanitizeLogs
{
    public function __invoke(Logger $logger): void
    {
        $monolog = $logger->getLogger();

        if (! $monolog instanceof Monolog) {
            return;
        }

        foreach ($monolog->getProcessors() as $processor) {
            if ($processor instanceof SafeLogProcessor) {
                return;
            }
        }
        $monolog->pushProcessor(new SafeLogProcessor);
    }
}
