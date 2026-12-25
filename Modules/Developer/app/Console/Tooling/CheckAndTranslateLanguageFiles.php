<?php

declare(strict_types=1);

namespace Modules\Developer\Console\Tooling;

use Exception;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Modules\Developer\Developer\PhpLanguageFiles;
use Modules\Developer\Developer\Translation\GoogleTranslate;
use Modules\Developer\Developer\Translation\LibreTranslate;

class CheckAndTranslateLanguageFiles extends Command
{
    protected $signature = 'translations:check-and-translate
                            {--source= : Source language code}
                            {--target= : Target language codes (comma separated)}
                            {--path= : Paths to be translated (comma separated)}
                            {--file= : Specific file to be translated}
                            {--service= : Translation service to use (google|libre)}';

    protected $description = 'Check and translate language files, and log the details';

    protected $libreTranslateService;

    protected $translationLog = [];

    public function __construct(LibreTranslate $libreTranslateService)
    {
        parent::__construct();
        $this->libreTranslateService = $libreTranslateService;
    }

    public function handle()
    {
        $sourceLocale = $this->option('source') ?? 'en';
        $targetLocales = explode(',', $this->option('target') ?? '');
        $paths = explode(',', $this->option('path') ?? '');
        $specificFile = $this->option('file');
        $service = $this->option('service') ?? 'google';
        $jsonLogFilePath = storage_path('generated/reports/translation_log.json');
        // Default log file path
        $locales = array_keys(config('laravellocalization.supportedLocales') ?? []);
        $this->info("Source Locale: {$sourceLocale}");
        $this->info('Target Locales: ' . implode(', ', $targetLocales));
        $this->info('Paths: ' . implode(', ', $paths));
        $this->info("Log File: {$jsonLogFilePath}");
        $this->info("Specific File: {$specificFile}");
        $this->info("Translation Service: {$service}");

        if (! (bool) ($targetLocales[0])) {
            $targetLocales = $locales;
        } else {
            foreach ($targetLocales as $targetLocale) {
                if (! in_array($targetLocale, $locales)) {
                    $this->error("Invalid target locale specified: {$targetLocale}");

                    return;
                }
            }
        }

        if (! (bool) ($paths[0])) {
            $this->error('Please specify at least one path to be translated using the --path option.');

            return;
        }
        File::ensureDirectoryExists(dirname($jsonLogFilePath));
        $this->translationLog = $this->initializeTranslationLog($jsonLogFilePath);

        foreach ($paths as $path) {
            foreach ($targetLocales as $targetLocale) {
                if ($targetLocale === $sourceLocale) {
                    continue;
                }

                if ($specificFile) {
                    $this->translateLanguageFiles($path, $sourceLocale, $targetLocale, $jsonLogFilePath, $specificFile, $service);
                } else {
                    $this->translateAllFilesInPath($path, $sourceLocale, $targetLocale, $jsonLogFilePath, $service);
                }
            }
        }
        $this->info('Translation check and process completed.');
    }

    /**
     * Initializes or creates a translation log by reading from a JSON file if it exists.
     */
    private function initializeTranslationLog($jsonLogFilePath)
    {
        if (File::exists($jsonLogFilePath)) {
            return json_decode(File::get($jsonLogFilePath), true);
        }

        return [];
    }

    /**
     * Saves the current translation log to a JSON file for future reference.
     */
    private function saveTranslationLog($jsonLogFilePath)
    {
        File::put($jsonLogFilePath, json_encode($this->translationLog, JSON_PRETTY_PRINT));
        $this->info("Saved translation log to {$jsonLogFilePath}");
    }

    /**
     * Translates all files within a directory path from the source to target locale.
     */
    private function translateAllFilesInPath($path, $sourceLocale, $targetLocale, $jsonLogFilePath, $service)
    {
        $sourceDir = base_path("{$path}/{$sourceLocale}");
        $targetDir = base_path("{$path}/{$targetLocale}");

        // Ensure source directory exists
        if (! File::exists($sourceDir) || ! is_dir($sourceDir)) {
            $this->error("Source directory does not exist or is not a directory: {$sourceDir}");

            return;
        }

        if (! File::exists($targetDir)) {
            File::makeDirectory($targetDir, 0755, true);
        }
        $files = File::allFiles($sourceDir);

        foreach ($files as $file) {
            $relativePath = $file->getRelativePathname();
            $this->translateLanguageFiles($path, $sourceLocale, $targetLocale, $jsonLogFilePath, $relativePath, $service);
        }
    }

    /**
     * Translates a specific language file from the source to target locale.
     */
    private function translateLanguageFiles($path, $sourceLocale, $targetLocale, $jsonLogFilePath, $specificFile, $service)
    {
        $relativeFilePath = "{$path}/{$sourceLocale}/" . ($specificFile ?? '');
        $sourceFilePath = base_path($relativeFilePath);
        $targetFilePath = base_path("{$path}/{$targetLocale}/" . ($specificFile ?? ''));
        $this->info("Source File Path: {$sourceFilePath}");
        $this->info("Target File Path: {$targetFilePath}");

        // Ensure the source file exists before proceeding
        if (! File::exists($sourceFilePath)) {
            $this->error("Source file does not exist: {$sourceFilePath}");

            return;
        }

        // Initialize target file if it doesn't exist
        if (! File::exists($targetFilePath)) {
            File::put($targetFilePath, "<?php\n\ndeclare(strict_types=1);\n\n\n\nreturn [];\n");
        }
        $sourceTranslations = app(PhpLanguageFiles::class)->load($sourceFilePath);
        $targetTranslations = app(PhpLanguageFiles::class)->load($targetFilePath);
        $updatedTranslations = $this->translateArray($sourceTranslations, $targetTranslations, $sourceLocale, $targetLocale, $relativeFilePath, [], $service);
        $this->saveTranslations($targetFilePath, $updatedTranslations);
        $this->saveTranslationLog($jsonLogFilePath);
    }

    /**
     * Translates an array of key-value pairs for nested translations and logs each entry.
     */
    private function translateArray($sourceArray, $targetArray, $sourceLocale, $targetLocale, $relativeFilePath, $currentPath, $service)
    {
        $translatedArray = $targetArray;
        $counter = 0;
        $pauseAfterRequests = 3;
        // Pause to prevent API rate limiting
        $longPause = rand(10, 30);

        foreach ($sourceArray as $key => $value) {
            $newPath = array_merge($currentPath, [$key]);
            $logKey = implode('.', $newPath);

            // Recursively translate nested arrays
            if (is_array($value)) {
                $this->info("Translating array for key: {$logKey}");
                $translatedArray[$key] = $this->translateArray($value, $targetArray[$key] ?? [], $sourceLocale, $targetLocale, $relativeFilePath, $newPath, $service);
            } elseif (isset($this->translationLog[$relativeFilePath][$logKey][$targetLocale])) {
                $translatedArray[$key] = $this->translationLog[$relativeFilePath][$logKey][$targetLocale]['translated'];
                $this->info("Already translated: {$logKey} for locale: {$targetLocale}");
            } else {
                try {
                    $this->info("Translating key: {$logKey} | Value: {$value}");

                    if ($service === 'google') {
                        $translatedArray[$key] = GoogleTranslate::translate($sourceLocale, $targetLocale, $value);
                    } else {
                        $translatedArray[$key] = $this->libreTranslateService->translate($value, $sourceLocale, $targetLocale);
                    }
                } catch (Exception $e) {
                    $this->error("Translation failed with {$service} for text: '{$value}' with error: {$e->getMessage()}");
                    $translatedArray[$key] = $this->fallbackTranslation($value, $sourceLocale, $targetLocale, $service);
                }
                $this->logTranslationStatus($relativeFilePath, $logKey, $value, $translatedArray[$key], $targetLocale);

                if ($service === 'google') {
                    sleep(rand(5, 20));
                    // Adding random sleep to prevent rate limiting for Google service
                    $counter++;

                    if ($counter % $pauseAfterRequests === 0) {
                        $this->info('Taking a longer pause to mimic human behavior...');
                        sleep($longPause);
                    }
                }
            }
        }

        // Remove obsolete keys in the target translation
        foreach ($targetArray as $key => $value) {
            $logKey = implode('.', array_merge($currentPath, [$key]));

            if (array_key_exists($key, $sourceArray)) {
                continue;
            }
            unset($translatedArray[$key]);

            if (isset($this->translationLog[$relativeFilePath][$logKey])) {
                unset($this->translationLog[$relativeFilePath][$logKey][$targetLocale]);
                $this->info("Removed obsolete key from log: {$logKey} for locale: {$targetLocale}");
            }
        }

        return $translatedArray;
    }

    /**
     * Saves the translated array back to a PHP language file.
     */
    private function saveTranslations($filePath, $translations)
    {
        app(PhpLanguageFiles::class)->write($filePath, $translations);
        $this->info("Saved translations to {$filePath}");
    }

    /**
     * Logs each translation status for easy reference in future runs.
     */
    private function logTranslationStatus($relativeFilePath, $key, $original, $translated, $targetLocale)
    {
        if (! isset($this->translationLog[$relativeFilePath])) {
            $this->translationLog[$relativeFilePath] = [];
        }

        if (! isset($this->translationLog[$relativeFilePath][$key])) {
            $this->translationLog[$relativeFilePath][$key] = [];
        }
        $this->translationLog[$relativeFilePath][$key][$targetLocale] = [
            'original' => $original,
            'translated' => $translated,
        ];
        $this->info("Logged translation: {$key} for locale: {$targetLocale} | Original: {$original} | Translated: {$translated}");
    }

    /**
     * Attempts a fallback translation if the primary translation service fails.
     */
    private function fallbackTranslation($value, $sourceLocale, $targetLocale, $service)
    {
        $this->info('Attempting to use fallback translation service...');
        $fallbackService = $service === 'google' ? 'libre' : 'google';

        try {
            return $fallbackService === 'google' ? GoogleTranslate::translate($sourceLocale, $targetLocale, $value) : $this->libreTranslateService->translate($value, $sourceLocale, $targetLocale);
        } catch (Exception $e) {
            $this->error("Fallback translation with {$fallbackService} also failed for text: '{$value}' with error: {$e->getMessage()}");
            $this->saveTranslationLog(storage_path('generated/reports/translation_log.json'));

            exit(1);
        }
    }
}
