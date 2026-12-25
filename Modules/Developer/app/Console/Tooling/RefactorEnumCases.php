<?php

declare(strict_types=1);

namespace Modules\Developer\Console\Tooling;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class RefactorEnumCases extends Command
{
    protected $signature = 'enum:refactor-cases';

    protected $description = 'Refactor enum case names from UPPER_CASE to PascalCase in app/Enums and Modules/*/Enums';

    /**
     * List of enum classes and corresponding refactored cases.
     */
    protected $enumCases = [];

    /**
     * Execute the command to refactor enum case names.
     */
    public function handle()
    {
        // Define the directories to search for enums
        $directories = [
            app_path('Enums'),
            base_path('Modules/*/app/Enums'),
        ];

        // Refactor each enum file in the specified directories
        foreach ($directories as $directory) {
            $files = File::glob($directory . '/*.php');

            foreach ($files as $file) {
                $this->refactorEnumFile($file);
            }
        }
        // Refactor all enum case references in the project files
        $this->refactorEnumReferences();
        $this->info('Enum case names and references refactored successfully.');
    }

    /**
     * Refactor enum cases in a specific enum file.
     * Converts case names to PascalCase and updates self:: references.
     */
    private function refactorEnumFile(string $filePath)
    {
        $content = File::get($filePath);

        // Extract the enum class name from the file
        if (! preg_match('/enum\s+(\w+)\s*:/', $content, $matches)) {
            return;
        }
        $enumClassName = $matches[1];
        // e.g., FooterTypeEnum
        // Refactor UPPER_CASE to PascalCase and store changes
        $content = preg_replace_callback('/case\s+([A-Z_]+)\s+=\s+\'(.+?)\';/', function ($matches) use ($enumClassName) {
            $upperCase = $matches[1];
            $pascalCase = Str::studly(strtolower($upperCase));
            // Record refactoring in enumCases for global replacements
            $this->enumCases[$enumClassName][$upperCase] = $pascalCase;

            return "case {$pascalCase} = '{$matches[2]}';";
        }, $content);
        // Update self::CONSTANT references in methods
        $content = preg_replace_callback('/self::([A-Z_]+)/', function ($matches) {
            return 'self::' . Str::studly(strtolower($matches[1]));
        }, $content);
        // Save modified content to the enum file
        File::put($filePath, $content);
    }

    /**
     * Refactor enum constant references in all project files.
     */
    private function refactorEnumReferences()
    {
        // Directories to scan for enum references
        $directories = [
            app_path(),
            base_path('Modules'),
        ];

        foreach ($directories as $directory) {
            $files = File::allFiles($directory);

            foreach ($files as $file) {
                $this->refactorEnumReferencesInFile($file);
            }
        }
    }

    /**
     * Refactor enum constant usages in a single file.
     */
    private function refactorEnumReferencesInFile($filePath)
    {
        $content = File::get($filePath);

        // Replace each enum constant reference based on stored mappings
        foreach ($this->enumCases as $enumClass => $caseMappings) {
            foreach ($caseMappings as $oldConstant => $newConstant) {
                $content = preg_replace("/{$enumClass}::{$oldConstant}/", "{$enumClass}::{$newConstant}", $content);
            }
        }
        // Save updated content to the file
        File::put($filePath, $content);
    }
}
