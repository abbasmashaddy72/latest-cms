<?php

declare(strict_types=1);

namespace Modules\Developer\Console\Tooling;

use Illuminate\Console\Command;
use Modules\Developer\Developer\PhpLanguageFiles;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RecursiveRegexIterator;
use RegexIterator;

class ReplaceLangFiles extends Command
{
    protected $signature = 'replace:lang-files {--key=} {--file=}';

    protected $description = 'Replace specified key values in specified language files';

    /**
     * Main command handler. Ensures required options are provided and initiates replacement.
     */
    public function handle()
    {
        $key = $this->option('key');
        $file = $this->option('file');

        if (! $key || ! $file) {
            $this->error('Both --key and --file options are required.');

            return Command::FAILURE;
        }
        $directory = base_path($file);
        $replacements = [
            'ar' => 'إعدادات المدير',
            'en' => 'Admin Config',
            'es' => 'Configuración de Administrador',
            'ka' => 'ადმინისტრატორის კონფიგურაცია',
            'pt_BR' => 'Configuração de Admin',
            'tr' => 'Yönetici Ayarları',
            'vi' => 'Cấu Hình Quản Trị',
            'it' => 'Configurazione Admin',
            'nl' => 'Beheerconfiguratie',
        ];
        $this->replaceInFiles($directory, $key, $replacements);
        $this->info('Replacement completed successfully.');

        return Command::SUCCESS;
    }

    /**
     * Scans files in the directory, applying replacements as specified by language folder.
     */
    protected function replaceInFiles($directory, $key, $replacements)
    {
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory));
        $files = new RegexIterator($iterator, '/^.+\.php$/i', RecursiveRegexIterator::GET_MATCH);

        foreach ($files as $file) {
            $filePath = $file[0];
            $this->info("Processing file: {$filePath}");
            $langFolder = basename(dirname($filePath));

            if (! isset($replacements[$langFolder])) {
                continue;
            }
            $replaceValue = $replacements[$langFolder];
            $array = app(PhpLanguageFiles::class)->load($filePath);
            $updatedArray = $this->updateNestedArrayValue($array, $key, $replaceValue);
            app(PhpLanguageFiles::class)->write($filePath, $updatedArray);
        }
    }

    /**
     * Updates a deeply nested array by key using dot notation.
     */
    protected function updateNestedArrayValue(array &$array, $key, $value)
    {
        $keys = explode('.', $key);
        $temp = &$array;

        foreach ($keys as $keyPart) {
            $temp = &$temp[$keyPart];
        }
        $temp = $value;

        return $array;
    }
}
