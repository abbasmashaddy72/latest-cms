<?php

namespace Modules\Developer\Console\Tooling;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Modules\Developer\Developer\SourceDiscovery;

class AddStrictTypes extends Command
{
    protected $signature = 'code:add-strict-types';

    protected $description = 'Add declare(strict_types=1); to PHP files in application directories only.';

    public function handle()
    {
        // Directories to search for PHP files
        $directories = [
            app_path(),
            // core app directory
            base_path('Modules/*/app'),
        ];
        // Define patterns to exclude based on structure
        $excludedPatterns = [
            '/config/',
            '/routes/',
            '/resources/',
            '/database/',
            '/lang/',
            '/tests/',
            '/storage/',
            '/bootstrap/',
        ];

        foreach (app(SourceDiscovery::class)->files($directories, ['php'], $excludedPatterns) as $file) {
            if (! str_ends_with($file->getFilename(), '.blade.php')) {
                $this->addStrictTypesToFile($file->getRealPath());
            }
        }
        $this->info('Added declare(strict_types=1); to relevant PHP files.');
    }

    /**
     * Determines if the file should be skipped based on directory patterns.
     */
    protected function shouldSkipFile(string $filePath, array $excludedPatterns): bool
    {
        foreach ($excludedPatterns as $pattern) {
            if (str_contains($filePath, $pattern)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Adds declare(strict_types=1); at the top of a PHP file if not present.
     */
    protected function addStrictTypesToFile(string $filePath): void
    {
        $content = File::get($filePath);

        if (strpos($content, 'declare(strict_types=1);') !== false) {
            return;
        }
        // Insert strict types after PHP opening tag
        $content = preg_replace('/<\?php\s*/', "<?php\n\ndeclare(strict_types=1);\n\n", $content);
        File::put($filePath, $content);
        $this->info("Updated: {$filePath}");
    }
}
