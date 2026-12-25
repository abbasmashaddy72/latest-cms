<?php

declare(strict_types=1);

namespace Modules\Developer\Console\Tooling;

use Illuminate\Console\Command;
use Modules\Developer\Developer\ModuleScaffolder;
use Throwable;

class GenerateModule extends Command
{
    protected $signature = 'foundation:make-module {name} {--requires=* : Additional hard module keys} {--plugin : Include the configured optional UI adapter}';

    protected $description = 'Generate a disabled, independently bootable module with owned contracts, tests and documentation';

    public function handle(ModuleScaffolder $scaffolder): int
    {
        try {
            $templates = $this->option('plugin') ? [config('foundation.scaffolding.plugin', [])] : [];

            if ($this->option('plugin') && ($templates[0]['files'] ?? []) === []) {
                $this->error('The optional plugin template adapter is unavailable.');

                return self::FAILURE;
            }
            $path = $scaffolder->generate((string) $this->argument('name'), $this->option('requires'), $templates);
            $this->info('Generated ' . $path . '. It is disabled; complete source docs and run composer dump-autoload --no-scripts before enabling it.');

            return self::SUCCESS;
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }
}
