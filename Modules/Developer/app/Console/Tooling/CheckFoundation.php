<?php

declare(strict_types=1);

namespace Modules\Developer\Console\Tooling;

use Illuminate\Console\Command;
use Modules\Developer\Developer\FoundationInspector;
use Throwable;

class CheckFoundation extends Command
{
    protected $signature = 'foundation:check {--module=* : Limit standards checks to owned module keys; graph validation always checks every module}';

    protected $description = 'Validate module graph, neutral source boundaries, naming, foreign-key/disk exceptions and test discovery';

    public function handle(FoundationInspector $inspector): int
    {
        try {
            $requestedModules = $this->option('module');
            $findings = $inspector->inspect(($requestedModules ? $requestedModules : ['base']));

            foreach ($findings as $finding) {
                $this->error($finding['code'] . ': ' . $finding['path'] . ' — ' . $finding['reason']);
            }
            $this->line(count($findings) . ' unexplained foundation findings.');

            return $findings === [] ? self::SUCCESS : self::FAILURE;
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }
}
