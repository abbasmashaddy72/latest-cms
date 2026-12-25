<?php

declare(strict_types=1);

namespace Modules\Developer\Developer;

use Illuminate\Filesystem\Filesystem;
use LogicException;
use Modules\Base\Modules\DocumentationDefinition;
use Modules\Base\Modules\ModuleRegistry;

readonly class DocumentationPublisher
{
    public function __construct(private ModuleRegistry $registry, private Filesystem $files, private string $root, private array $productPages = []) {}

    public function catalogue(): array
    {
        $pages = $this->productPages;

        foreach ($this->registry->all() as $module) {
            $pages = [
                ...$pages,
                ...$module->documentation,
            ];
        }
        $catalogue = [];

        foreach ($pages as $page) {
            if (! $page instanceof DocumentationDefinition) {
                throw new LogicException('Documentation contributions require neutral metadata.');
            }
            $key = $page->version . '/' . $page->key;

            if (isset($catalogue[$key])) {
                throw new LogicException("Duplicate documentation target [{$key}].");
            }
            $catalogue[$key] = $page;
        }
        ksort($catalogue);

        return $catalogue;
    }

    public function validate(DocumentationDefinition $page): string
    {
        $source = realpath($this->root . '/' . $page->source);

        if ($source === false || ! str_starts_with($source, $this->root . DIRECTORY_SEPARATOR)) {
            throw new LogicException("Missing or escaping documentation source [{$page->source}].");
        }
        $markdown = $this->files->get($source);

        if (mb_strlen(trim($markdown)) < 350 || ! preg_match('/^#\s+\S/m', $markdown) || preg_match('/\bTODO\b|\bTBD\b|REPLACE_ME|\{\{[a-z_]+\}\}/i', $markdown)) {
            throw new LogicException("Incomplete documentation source [{$page->source}].");
        }

        return $markdown;
    }

    public function publish(string $output, bool $check = false): array
    {
        $inRepository = str_starts_with($output, $this->root . DIRECTORY_SEPARATOR);
        // The test runner can relocate Laravel storage outside the repository.
        // Permit only its isolated report directory, and only during tests.
        $inTestReports = app()->runningUnitTests()
            && str_starts_with($output, storage_path('test-reports') . DIRECTORY_SEPARATOR);

        if ((! $inRepository && ! $inTestReports) || str_contains($output, '..') || str_contains($output, '/public/')) {
            throw new LogicException('Generated documentation must remain in the private repository tree or isolated test reports.');
        }
        $catalogue = $this->catalogue();
        $documents = [];
        $map = [];

        foreach ($catalogue as $key => $page) {
            $markdown = $this->validate($page);
            $this->validateLinks($markdown, $page, $catalogue);
            $documents[$key . '.md'] = $this->generatedPage($page, $markdown);
            $map[$key] = [
                ...get_object_vars($page),
                'target' => $key . '.md',
                'source_sha256' => hash('sha256', $markdown),
            ];
        }
        $documents['source-map.json'] = json_encode([
            'schema_version' => 1,
            'pages' => $map,
            'generated' => array_keys($documents),
        ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n";
        $previous = $this->files->exists($output . '/source-map.json') ? json_decode($this->files->get($output . '/source-map.json'), true, 512, JSON_THROW_ON_ERROR) : [];
        $stale = array_values(array_diff($previous['generated'] ?? [], array_keys($documents)));
        $changed = count($stale);

        foreach ($documents as $relative => $contents) {
            $path = $output . '/' . $relative;

            if (! $this->files->exists($path) || $this->files->get($path) !== $contents) {
                $changed++;

                if (! $check) {
                    $this->files->ensureDirectoryExists(dirname($path));
                    $this->files->replace($path, $contents, 0644);
                }
            }
        }

        foreach ($stale as $relative) {
            if (! preg_match('/^\d+\.\d+\/[a-z][a-z0-9-]*\.md$/D', $relative)) {
                throw new LogicException('Invalid previous generated documentation target.');
            }

            if (! $check) {
                $this->files->delete($output . '/' . $relative);
            }
        }

        return [
            'pages' => count($catalogue),
            'changed' => $changed,
            'stale' => $stale,
        ];
    }

    private function generatedPage(DocumentationDefinition $page, string $markdown): string
    {
        $marker = '<!-- Generated from ' . $page->source . ". Edit the source. -->\n\n";

        if (preg_match('/\A---\R.*?\R---\R?/s', $markdown, $frontMatter) === 1) {
            return $frontMatter[0] . "\n" . $marker . substr($markdown, strlen($frontMatter[0]));
        }

        return $marker . $markdown;
    }

    private function validateLinks(string $markdown, DocumentationDefinition $page, array $catalogue): void
    {
        preg_match_all('/\[[^\]]+\]\(([^)\s]+)(?:\s+"[^"]*")?\)/', $markdown, $links);

        foreach ($links[1] as $link) {
            if (str_starts_with($link, '#') || preg_match('/^https?:\/\//', $link)) {
                continue;
            }
            $target = explode('#', $link, 2)[0];

            if (str_starts_with($target, '/docs/')) {
                if (! isset($catalogue[substr($target, 6)])) {
                    throw new LogicException("Stale documentation link [{$page->key}:{$link}].");
                }
            } else {
                $relativeSegments = array_merge(
                    dirname($page->key) === '.' ? [] : explode('/', dirname($page->key)),
                    explode('/', preg_replace('/\.md$/i', '', $target)),
                );
                $resolvedSegments = [];

                foreach ($relativeSegments as $segment) {
                    if ($segment === '' || $segment === '.') {
                        continue;
                    }

                    if ($segment === '..') {
                        if ($resolvedSegments === []) {
                            throw new LogicException("Escaping documentation link [{$page->key}:{$link}].");
                        }

                        array_pop($resolvedSegments);

                        continue;
                    }

                    $resolvedSegments[] = $segment;
                }

                if (isset($catalogue[$page->version . '/' . implode('/', $resolvedSegments)])) {
                    continue;
                }

                $source = realpath($this->root . '/' . dirname($page->source) . '/' . $target);

                if ($source === false || ! str_starts_with($source, $this->root . DIRECTORY_SEPARATOR)) {
                    throw new LogicException("Stale source link [{$page->key}:{$link}].");
                }
            }
        }
    }
}
