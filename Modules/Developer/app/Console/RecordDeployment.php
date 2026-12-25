<?php

declare(strict_types=1);

namespace Modules\Developer\Console;

use Illuminate\Console\Command;
use Modules\Base\Diagnostics\Diagnostics;
use Modules\Developer\Services\DeploymentHistory;
use Throwable;

class RecordDeployment extends Command
{
    protected $signature = 'developer:release {release} {--commit=} {--state=deployed} {--reason=} {--execute}';

    protected $description = 'Preview or record an operator-supplied release receipt in central deployment history.';

    public function handle(DeploymentHistory $history): int
    {
        try {
            $arguments = [
                (string) $this->argument('release'),
                (string) $this->option('commit'),
                (string) $this->option('state'),
                (string) $this->option('reason'),
            ];
            $result = $this->option('execute') ? $history->record(...$arguments)->toArray() : $history->preview(...$arguments);
            $this->line(json_encode($result, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR));

            return self::SUCCESS;
        } catch (Throwable $exception) {
            Diagnostics::failure('developer', 'developer.console.failed', $exception);
            $this->error('Operation failed. Review the sanitized application incident log.');

            return self::FAILURE;
        }
    }
}
