<?php

declare(strict_types=1);

namespace Modules\Filament\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class ChangelogService
{
    /**
     * @return Collection<int, array{
     *     id: string,
     *     date: string,
     *     title: string,
     *     commit: string,
     *     status: string,
     *     verified_at: string|null,
     *     category: string,
     *     description: string,
     *     impact: string|null
     * }>
     */
    public function getEntries(
        string $type = 'central',
        ?string $search = null,
        ?string $status = null,
        ?string $category = null,
        ?string $date = null
    ): Collection {
        $path = $this->getFilePath($type);

        if (! file_exists($path)) {
            return collect();
        }

        $entries = $this->parseFile($path);

        return $entries->when($search, function (Collection $collection, string $search): Collection {
            $needle = strtolower(trim($search));

            return $collection->filter(function (array $entry) use ($needle): bool {
                return str_contains(strtolower($entry['title']), $needle)
                    || str_contains(strtolower($entry['description']), $needle)
                    || str_contains(strtolower($entry['category']), $needle)
                    || str_contains(strtolower($entry['commit']), $needle)
                    || str_contains(strtolower($entry['impact'] ?? ''), $needle);
            });
        })
            ->when($status && $status !== 'all', function (Collection $collection) use ($status): Collection {
                $filter = strtolower($status);

                if ($filter === 'verified') {
                    return $collection->filter(fn (array $entry): bool => str_starts_with(strtolower($entry['status']), 'verified'));
                }

                if ($filter === 'unverified') {
                    return $collection->filter(fn (array $entry): bool => str_contains(strtolower($entry['status']), 'unverified') || str_contains(strtolower($entry['status']), 'pending'));
                }

                return $collection->filter(fn (array $entry): bool => strtolower($entry['status']) === $filter);
            })
            ->when($category && $category !== 'all', function (Collection $collection) use ($category): Collection {
                return $collection->filter(fn (array $entry): bool => strtolower($entry['category']) === strtolower($category));
            })
            ->when($date && $date !== 'all', function (Collection $collection) use ($date): Collection {
                return $collection->filter(fn (array $entry): bool => str_starts_with($entry['date'], $date));
            })->values();
    }

    public function getFilePath(string $type): string
    {
        return match (strtolower($type)) {
            'developer' => base_path('CHANGELOG.md'),
            'central' => base_path('changelogs/central.md'),
            'insure360', 'client' => base_path('changelogs/insure360.md'),
            'cms' => base_path('changelogs/cms.md'),
            default => base_path('CHANGELOG.md'),
        };
    }

    /**
     * @return Collection<int, array{
     *     id: string,
     *     date: string,
     *     title: string,
     *     commit: string,
     *     status: string,
     *     verified_at: string|null,
     *     category: string,
     *     description: string,
     *     impact: string|null
     * }>
     */
    public function parseFile(string $filePath): Collection
    {
        if (! file_exists($filePath)) {
            return collect();
        }

        $content = file_get_contents($filePath);
        $lines = explode("\n", (string) $content);

        $entries = [];
        $currentDate = '';
        $currentEntry = null;
        $currentField = null;

        foreach ($lines as $line) {
            $trimmed = trim($line);

            if ($trimmed === '') {
                continue;
            }

            if (preg_match('/^(?:-{3,}|\*{3,}|_{3,})$/', $trimmed)) {
                $currentField = null;

                continue;
            }

            if (str_starts_with($trimmed, '## [')) {
                $currentDate = Str::between($trimmed, '[', ']');
                $currentField = null;
            } elseif (str_starts_with($trimmed, '### ')) {
                if ($currentEntry !== null) {
                    $entries[] = $this->finalizeEntry($currentEntry);
                }

                $rawTitle = trim(substr($trimmed, 4));
                $status = 'Unverified';
                $title = $rawTitle;

                if (str_starts_with($rawTitle, '[Verified]')) {
                    $status = 'Verified';
                    $title = trim(substr($rawTitle, strlen('[Verified]')));
                } elseif (str_starts_with($rawTitle, '[Unverified]')) {
                    $status = 'Unverified';
                    $title = trim(substr($rawTitle, strlen('[Unverified]')));
                }

                $currentEntry = [
                    'id' => $currentDate . '-' . Str::slug(substr($title, 0, 30)),
                    'date' => $currentDate,
                    'title' => $title,
                    'status' => $status,
                    'commit' => '',
                    'verified_at' => null,
                    'category' => 'General',
                    'description' => '',
                    'impact' => null,
                ];
                $currentField = null;
            } elseif ($currentEntry !== null) {
                if (preg_match('/^-\s*\*\*Commit:\*\*\s*`?([^`\s]+)`?/i', $trimmed, $matches)) {
                    $currentEntry['commit'] = $matches[1];
                    $currentEntry['id'] = $matches[1] === 'Pending'
                        ? $currentDate . '-pending-' . Str::slug(substr($currentEntry['title'], 0, 20))
                        : $currentDate . '-' . $matches[1];
                    $currentField = null;
                } elseif (preg_match('/^-\s*\*\*Status:\*\*\s*(.+)/i', $trimmed, $matches)) {
                    $currentEntry['status'] = trim($matches[1]);
                    $currentField = null;
                } elseif (preg_match('/^-\s*\*\*Verified At:\*\*\s*(.+)/i', $trimmed, $matches)) {
                    $currentEntry['verified_at'] = trim($matches[1]);
                    $currentField = null;
                } elseif (preg_match('/^-\s*\*\*Category:\*\*\s*(.+)/i', $trimmed, $matches)) {
                    $currentEntry['category'] = trim($matches[1]);
                    $currentField = null;
                } elseif (preg_match('/^-\s*\*\*Description:\*\*\s*(.*)/i', $trimmed, $matches)) {
                    $currentEntry['description'] = trim($matches[1]);
                    $currentField = 'description';
                } elseif (preg_match('/^-\s*\*\*(?:User Impact|Technical Notes):\*\*\s*(.*)/i', $trimmed, $matches)) {
                    $currentEntry['impact'] = trim($matches[1]);
                    $currentField = 'impact';
                } elseif ($currentField !== null && (str_starts_with($trimmed, '-') || str_starts_with($trimmed, '*') || str_starts_with($line, '  ') || str_starts_with($line, "\t"))) {
                    if ($currentEntry[$currentField] !== '') {
                        $currentEntry[$currentField] .= "\n" . $trimmed;
                    } else {
                        $currentEntry[$currentField] = $trimmed;
                    }
                }
            }
        }

        if ($currentEntry !== null) {
            $entries[] = $this->finalizeEntry($currentEntry);
        }

        return collect($entries);
    }

    /**
     * @return array<string, string>
     */
    public function getCategories(string $type = 'central'): array
    {
        $categories = $this->parseFile($this->getFilePath($type))
            ->pluck('category')
            ->filter()
            ->unique()
            ->sort()
            ->values()
            ->all();

        return array_combine($categories, $categories);
    }

    /**
     * @return array<string, string>
     */
    public function getYears(string $type = 'central'): array
    {
        $years = $this->parseFile($this->getFilePath($type))
            ->pluck('date')
            ->map(fn (string $date): string => substr($date, 0, 4))
            ->filter()
            ->unique()
            ->sortDesc()
            ->values()
            ->all();

        return array_combine($years, $years);
    }

    /**
     * @return array{total: int, verified: int, unverified: int}
     */
    public function getStats(string $type = 'central'): array
    {
        $entries = $this->parseFile($this->getFilePath($type));

        $verifiedCount = $entries->filter(fn (array $e): bool => str_starts_with(strtolower($e['status']), 'verified'))
            ->count();
        $unverifiedCount = $entries->filter(fn (array $e): bool => str_contains(strtolower($e['status']), 'unverified') || str_contains(strtolower($e['status']), 'pending'))
            ->count();

        return [
            'total' => $entries->count(),
            'verified' => $verifiedCount,
            'unverified' => $unverifiedCount,
        ];
    }

    /**
     * @param array{
     *     id: string,
     *     date: string,
     *     title: string,
     *     commit: string,
     *     status: string,
     *     verified_at: string|null,
     *     category: string,
     *     description: string,
     *     impact: string|null
     * } $entry
     * @return array{
     *     id: string,
     *     date: string,
     *     title: string,
     *     commit: string,
     *     status: string,
     *     verified_at: string|null,
     *     category: string,
     *     description: string,
     *     impact: string|null
     * }
     */
    protected function finalizeEntry(array $entry): array
    {
        $entry['description'] = trim((string) preg_replace('/\n*-{3,}\s*$/', '', $entry['description']));

        if ($entry['impact'] !== null) {
            $cleanedImpact = trim((string) preg_replace('/\n*-{3,}\s*$/', '', $entry['impact']));
            $entry['impact'] = $cleanedImpact !== '' ? $cleanedImpact : null;
        }

        return $entry;
    }
}
