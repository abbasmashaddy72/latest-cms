<?php

declare(strict_types=1);

namespace Modules\Developer\Console\Tooling;

use Illuminate\Console\Command;
use Modules\Developer\Developer\DocumentationPublisher;
use Throwable;

class BuildDocumentation extends Command
{
    protected $signature = 'foundation:docs {--check : Verify sources, links and generated output without writing}';

    protected $description = 'Build private versioned documentation from canonical owner Markdown';

    public function handle(DocumentationPublisher $publisher): int
    {
        try {
            $result = $publisher->publish(resource_path('docs'), (bool) $this->option('check'));
            $this->line($result['pages'] . ' source pages; ' . $result['changed'] . ' generated changes.');

            return $this->option('check') && $result['changed'] > 0 ? self::FAILURE : self::SUCCESS;
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }
    }
}
