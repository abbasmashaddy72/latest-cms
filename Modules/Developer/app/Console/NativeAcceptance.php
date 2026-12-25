<?php

declare(strict_types=1);

namespace Modules\Developer\Console;

use Illuminate\Console\Command;
use Modules\Base\Diagnostics\Diagnostics;
use Modules\Developer\Services\NativeAcceptanceRunner;
use Throwable;

class NativeAcceptance extends Command
{
    protected $signature = 'architecture:acceptance-native {--workers : Run the opt-in private MariaDB/Redis worker suite}';

    protected $description = 'Execute the isolated native suite and save reconciled source-matched JUnit evidence.';

    public function handle(NativeAcceptanceRunner $runner): int
    {
        try {
            $result = $runner->run((bool) $this->option('workers'));
            $summary = $result['summary'];
            $this->line($summary['tests'] . ' tests; ' . $summary['assertions'] . ' assertions; ' . $summary['status'] . '.');
            $this->line('Evidence manifest: ' . $result['manifest']);

            return $summary['status'] === 'passed' ? self::SUCCESS : self::FAILURE;
        } catch (Throwable $exception) {
            Diagnostics::failure('developer', 'developer.console.failed', $exception);
            $this->error('Operation failed. Review the sanitized application incident log.');

            return self::FAILURE;
        }
    }
}
