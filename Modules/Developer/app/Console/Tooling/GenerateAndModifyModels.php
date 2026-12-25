<?php

declare(strict_types=1);

namespace Modules\Developer\Console\Tooling;

use Illuminate\Console\Command;

class GenerateAndModifyModels extends Command
{
    protected $signature = 'models:generate-and-modify {--replace : Replace original .php files with .bkp versions}';

    protected $description = 'Generate model structure JSON and modify models based on the JSON file';

    /**
     * Execute the command by generating model JSON and modifying models with optional replacement.
     */
    public function handle()
    {
        $this->info('Step 1: Generating model structure JSON...');
        $this->call('models:generate-structure-json');
        $this->info('Step 2: Modifying models from generated JSON...');
        // Determine if the --replace option is set
        $replaceOption = $this->option('replace') ? '--replace' : '';
        // Run modification command with replacement option if applicable
        $this->call('models:generate-modified-from-json', ['--replace' => $replaceOption]);
        $this->info('All steps completed successfully.');
    }
}
