<?php

declare(strict_types=1);

namespace Modules\Filament\Console\Developer;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class UpdateBladeComponents extends Command
{
    protected $signature = 'blade:update-components {moduleName}';

    protected $description = 'Update component references in Blade files';

    // Patterns to exclude from modification
    protected $excludedPatterns = [
        'x-ri',
        'x-filament',
        'x-dynamic-component :component="$item->icon"',
        'x-slot',
    ];

    /**
     * Handle the command execution, updating Blade files for the specified module.
     */
    public function handle()
    {
        $moduleName = $this->argument('moduleName');
        $moduleLowercase = strtolower($moduleName);
        $modulePath = module_path($moduleName, 'resources/views');
        $this->info("Processing module: {$moduleName} at {$modulePath}");

        if (File::exists($modulePath)) {
            $this->updateBladeFiles($modulePath, $moduleLowercase);
            $this->info("Component references updated successfully in the {$moduleName} module.");
        } else {
            $this->error("Module path {$modulePath} does not exist.");
        }
    }

    /**
     * Update component references in all Blade files within the specified directory.
     */
    protected function updateBladeFiles($path, $moduleLowercase)
    {
        $files = File::allFiles($path);
        $this->info(count($files) . ' Blade files found.');

        foreach ($files as $file) {
            $filePath = $file->getRealPath();

            if ($this->isBladeFile($filePath)) {
                $this->updateFile($filePath, $moduleLowercase);
            } else {
                $this->warn("Skipped non-Blade file: {$filePath}");
            }
        }
    }

    /**
     * Check if a file is a Blade file by its extension.
     */
    protected function isBladeFile($filePath)
    {
        return substr($filePath, -10) === '.blade.php';
    }

    /**
     * Update component tags within a specific Blade file.
     */
    protected function updateFile($filePath, $moduleLowercase)
    {
        $content = File::get($filePath);
        $lines = explode(PHP_EOL, $content);
        $updatedLines = [];

        foreach ($lines as $line) {
            $originalLine = $line;

            // Skip lines with excluded patterns
            if ($this->shouldSkipLine($line)) {
                $updatedLines[] = $line;

                continue;
            }
            // Modify opening and closing component tags
            $line = $this->updateComponentTags($line, $moduleLowercase);

            // Log modified lines for debugging
            if ($originalLine !== $line) {
                $this->info("Updated line: \x1b[32m{$originalLine}\x1b[0m to \x1b[31m{$line}\x1b[0m");
            }
            $updatedLines[] = $line;
        }
        $updatedContent = implode(PHP_EOL, $updatedLines);

        // Write the updated content back if any changes were made
        if ($content !== $updatedContent) {
            File::put($filePath, $updatedContent) ? $this->info("Updated {$filePath}") : $this->error("Failed to write to {$filePath}");
        } else {
            $this->warn("No changes made to {$filePath}. Check the regex pattern.");
        }
    }

    /**
     * Determine if a line should be skipped based on excluded patterns.
     */
    protected function shouldSkipLine($line)
    {
        foreach ($this->excludedPatterns as $pattern) {
            if (strpos(ltrim($line), '<' . $pattern) === 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * Update the component tags in a line, prefixing them with the module name.
     */
    protected function updateComponentTags($line, $moduleLowercase)
    {
        // Update opening tags like <x-component>
        $line = preg_replace_callback('/(<x-)(?!' . $moduleLowercase . ')([\w.-]+)/i', function ($matches) use ($moduleLowercase) {
            return '<x-' . $moduleLowercase . '::' . $matches[2];
        }, $line);

        // Update closing tags like </x-component>
        return preg_replace_callback('/(<\/x-)(?!' . $moduleLowercase . ')([\w.-]+)>/i', function ($matches) use ($moduleLowercase) {
            return '</x-' . $moduleLowercase . '::' . $matches[2] . '>';
        }, $line);
    }
}
