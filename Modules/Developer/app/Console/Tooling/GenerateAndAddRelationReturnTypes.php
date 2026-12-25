<?php

declare(strict_types=1);

namespace Modules\Developer\Console\Tooling;

use Illuminate\Console\Command;

class GenerateAndAddRelationReturnTypes extends Command
{
    protected $signature = 'models:generate-and-add-relation-return-types';

    protected $description = 'Generate model relations JSON and add return type hints based on the JSON file';

    /**
     * Execute the command by generating model relations JSON and adding return types.
     */
    public function handle()
    {
        $this->info('Step 1: Generating model relations JSON...');
        $this->call('models:generate-relations-json');
        // Generate relations JSON
        $this->info('Step 2: Adding return types from generated JSON...');
        $this->call('models:add-relation-return-types-from-json');
        // Apply return types based on JSON
        $this->info('All steps completed successfully.');
    }
}
