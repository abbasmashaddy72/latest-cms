<?php

declare(strict_types=1);

namespace Modules\Developer\Services;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class SourceIdentity
{
    public function hash(?string $root = null): string
    {
        $root ??= base_path();
        $files = [];

        foreach ([
            'app',
            'bootstrap',
            'config',
            'database',
            'Modules',
            'resources',
            'routes',
            'tests',
            'scripts',
            'tools',
            '.github',
            'docs/product',
        ] as $directory) {
            if (! is_dir($root . '/' . $directory)) {
                continue;
            }
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/' . $directory, FilesystemIterator::SKIP_DOTS));

            foreach ($iterator as $file) {
                if ($file->isFile() && ! $file->isLink() && ! str_contains($file->getPathname(), '/cache/') && ! str_contains($file->getPathname(), '/node_modules/') && ! str_contains($file->getPathname(), '/vendor/') && ! $this->isRuntimeDatabase($file->getPathname(), $root)) {
                    $files[substr($file->getPathname(), strlen($root) + 1)] = $file->getPathname();
                }
            }
        }

        foreach ([
            'composer.json',
            'composer.lock',
            'package.json',
            'package-lock.json',
            'modules_statuses.json',
            'phpunit.xml',
            'phpunit.native.xml',
            'phpstan.neon',
            'vite.config.js',
            'README.md',
        ] as $name) {
            if (is_file($root . '/' . $name)) {
                $files[$name] = $root . '/' . $name;
            }
        }
        ksort($files);
        $hash = hash_init('sha256');

        foreach ($files as $name => $path) {
            hash_update($hash, $name . "\0" . hash_file('sha256', $path) . "\n");
        }

        return hash_final($hash);
    }

    private function isRuntimeDatabase(string $path, string $root): bool
    {
        $relative = substr($path, strlen($root) + 1);

        // Reference and runtime SQLite files are not PHP/application source.
        // Geography snapshots may live under Modules/Base/database/.
        $databaseDirectory = str_starts_with($relative, 'database/')
            || preg_match('#^Modules/[^/]+/database/#D', $relative) === 1;

        return $databaseDirectory
            && preg_match('/(?:\.(?:sqlite3?|db)(?:-(?:journal|wal|shm))?|tenant_.+_db(?:-(?:journal|wal|shm))?)$/D', basename($relative)) === 1;
    }
}
