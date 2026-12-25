<?php

declare(strict_types=1);

namespace Modules\Developer\Developer;

use Illuminate\Support\Facades\File;
use Symfony\Component\Finder\SplFileInfo;

class SourceDiscovery
{
    /** @return array<int, string> */
    public function modules(): array
    {
        $root = base_path('Modules');

        if (! is_dir($root)) {
            return [];
        }

        $excluded = array_map('strtolower', (array) config('developer_tools.excluded_modules', []));
        $directories = array_filter(File::directories($root), static fn (string $path): bool => ! in_array(strtolower(basename($path)), $excluded, true));
        sort($directories, SORT_STRING);

        return $directories;
    }

    /**
     * Traverse the requested directories themselves, not only their immediate
     * children. This includes top-level PHP/Blade files and avoids test folders.
     *
     * @param array<int, string> $roots
     * @param array<int, string> $extensions
     * @param array<int, string> $ignore
     * @return array<int, SplFileInfo>
     */
    public function files(array $roots, array $extensions = ['php'], array $ignore = []): array
    {
        $files = [];
        $excluded = array_map('strtolower', (array) config('developer_tools.excluded_modules', []));

        foreach ($roots as $root) {
            if (is_dir($root)) {
                $directories = [$root];
            } else {
                $matchingDirectories = glob($root, GLOB_ONLYDIR);
                $directories = $matchingDirectories ? $matchingDirectories : [];
            }

            foreach ($directories as $directory) {
                foreach (File::allFiles($directory) as $file) {
                    $real = $file->getRealPath();

                    if ($real === false || ! is_file($real) || is_link($file->getPathname())) {
                        continue;
                    }

                    $path = str_replace('\\', '/', $real);
                    $normalized = '/' . ltrim($path, '/');

                    if (
                        ! in_array(strtolower($file->getExtension()), $extensions, true)
                        || preg_match('#/(?:vendor|node_modules|tests?|\.git|storage|cache|database|lang)/#i', $normalized)
                        || $this->isExcludedModule($normalized, $excluded)
                    ) {
                        continue;
                    }

                    foreach ($ignore as $fragment) {
                        if (str_contains($normalized, $fragment)) {
                            continue 2;
                        }
                    }

                    $files[$path] = $file;
                }
            }
        }

        ksort($files, SORT_STRING);

        return array_values($files);
    }

    /** @param array<string,string> $aliases */
    public function moduleDirectory(string $namespace, array $aliases = []): ?string
    {
        $mapped = $aliases[strtolower($namespace)] ?? $namespace;
        $name = $mapped;

        foreach ($this->modules() as $directory) {
            if (strcasecmp(basename($directory), $name) === 0) {
                return $directory;
            }
        }

        return null;
    }

    /** @param array<int, string> $excluded */
    private function isExcludedModule(string $path, array $excluded): bool
    {
        if (! preg_match('#/Modules/([^/]+)/#', $path, $match)) {
            return false;
        }

        return in_array(strtolower($match[1]), $excluded, true);
    }
}
