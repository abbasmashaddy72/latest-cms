<?php

declare(strict_types=1);

namespace Modules\Developer\Console\Tooling;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class FixMissingPhpTagsInLangFiles extends Command
{
    protected $signature = 'lang:fix-php-tags';

    protected $description = 'Check and fix missing PHP opening tags in language files';

    /**
     * Handle the command execution by scanning specified directories.
     */
    public function handle()
    {
        $directories = [
            base_path('lang'),
            base_path('Modules/*/lang'),
        ];

        foreach ($directories as $directory) {
            $this->scanDirectory($directory);
        }
        $this->info('PHP opening tags check and fix completed.');
    }

    /**
     * Scan a directory for PHP files and check each file for the PHP opening tag.
     */
    protected function scanDirectory($directory)
    {
        // Resolve wildcard directories
        $directories = File::glob($directory);

        foreach ($directories as $dir) {
            if (! File::isDirectory($dir)) {
                continue;
            }

            foreach (File::allFiles($dir) as $file) {
                if ($file->getExtension() === 'php') {
                    $this->checkAndFixPhpTag($file->getRealPath());
                }
            }
        }
    }

    /**
     * Check if a PHP file has the PHP opening tag and fix if it’s missing.
     *
     * @param string $filePath Full path of the file to check.
     */
    protected function checkAndFixPhpTag($filePath)
    {
        $content = File::get($filePath);

        if (strpos($content, '<?php') !== 0) {
            $this->info("Fixing PHP opening tag in: {$filePath}");
            $content = "<?php\n\n" . $content;
        }
        $content = preg_replace('/declare\(strict_types\s*=\s*1\);\s*/', '', $content);
        File::put($filePath, $content);
    }
}
