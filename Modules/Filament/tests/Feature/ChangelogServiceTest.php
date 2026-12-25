<?php

declare(strict_types=1);

namespace Modules\Filament\Tests\Feature;

use Mockery;
use Modules\Filament\Services\ChangelogService;
use Tests\TestCase;

class ChangelogServiceTest extends TestCase
{
    private ChangelogService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new ChangelogService;
    }

    public function test_all_panel_changelog_files_exist(): void
    {
        self::assertFileExists(base_path('CHANGELOG.md'));
        self::assertFileExists(base_path('changelogs/central.md'));
        self::assertFileExists(base_path('changelogs/insure360.md'));
        self::assertFileExists(base_path('changelogs/cms.md'));
    }

    public function test_changelog_entries_have_unique_ids_and_valid_verification_dates(): void
    {
        foreach (['developer', 'central', 'insure360', 'cms'] as $panel) {
            $entries = $this->service->getEntries($panel);

            self::assertSame($entries->count(), $entries->pluck('id')->unique()->count(), $panel);

            foreach ($entries as $entry) {
                if (str_starts_with($entry['status'], 'Verified')) {
                    self::assertNotNull($entry['verified_at'], $entry['title']);
                    self::assertGreaterThanOrEqual($entry['date'], substr($entry['verified_at'], 0, 10), $entry['title']);
                }
            }
        }
    }

    public function test_central_changelog_entries_are_parsed_correctly(): void
    {
        $entries = $this->service->getEntries('central');

        self::assertNotEmpty($entries);
        self::assertGreaterThanOrEqual(20, $entries->count());

        $first = $entries->first();
        self::assertNotNull($first);
        self::assertArrayHasKey('id', $first);
        self::assertArrayHasKey('date', $first);
        self::assertArrayHasKey('title', $first);
        self::assertArrayHasKey('category', $first);
        self::assertArrayHasKey('description', $first);

        $published = $entries->firstWhere('commit', '913251d8b');
        self::assertNotNull($published);
        self::assertSame('Platform Operations & Health', $published['category']);
        self::assertSame('2026-11-23', $published['date']);

        // Assert starts from first commit 3367fd4
        $last = $entries->last();
        self::assertNotNull($last);
        self::assertSame('3367fd4', $last['commit']);
        self::assertSame('2024-06-18', $last['date']);
    }

    public function test_insure360_changelog_entries_are_parsed_correctly(): void
    {
        $entries = $this->service->getEntries('insure360');

        self::assertNotEmpty($entries);
        self::assertGreaterThanOrEqual(15, $entries->count());

        $verified = $entries->firstWhere('commit', '9cae610cb');
        self::assertNotNull($verified);
        self::assertSame('Verified', $verified['status']);
        self::assertSame('2026-11-24', $verified['date']);

        $last = $entries->last();
        self::assertNotNull($last);
        self::assertSame('a77d27fcd', $last['commit']);
        self::assertSame('2024-06-28', $last['date']);
    }

    public function test_cms_changelog_entries_are_parsed_correctly(): void
    {
        $entries = $this->service->getEntries('cms');

        self::assertNotEmpty($entries);
        self::assertGreaterThanOrEqual(5, $entries->count());

        $published = $entries->firstWhere('commit', '913251d8b');
        self::assertNotNull($published);
        self::assertSame('Content Management', $published['category']);
        self::assertSame('2026-11-23', $published['date']);

        $last = $entries->last();
        self::assertNotNull($last);
        self::assertSame('7185e328c', $last['commit']);
        self::assertSame('2024-06-27', $last['date']);
    }

    public function test_developer_changelog_entries_are_parsed_correctly(): void
    {
        $entries = $this->service->getEntries('developer');

        self::assertNotEmpty($entries);
        self::assertGreaterThanOrEqual(20, $entries->count());

        $verified = $entries->firstWhere('commit', '9cae610cb');
        self::assertNotNull($verified);
        self::assertSame('Verified', $verified['status']);
        self::assertSame('2026-11-24', $verified['date']);

        $last = $entries->last();
        self::assertNotNull($last);
        self::assertSame('3367fd4', $last['commit']);
        self::assertSame('2024-06-18', $last['date']);
    }

    public function test_filter_by_verification_status(): void
    {
        $fixture = tempnam(sys_get_temp_dir(), 'insure360-changelog-');
        self::assertNotFalse($fixture);

        try {
            file_put_contents($fixture, <<<'MARKDOWN'
                ## [2026-11-27]

                ### [Verified] Confirmed release note
                - **Commit:** `1234567`
                - **Status:** Verified – Regression passed
                - **Verified At:** 2026-11-27

                ### [Unverified] Awaiting verification
                - **Commit:** `7654321`
                - **Status:** Unverified – Runtime replay pending
                MARKDOWN);
            $service = Mockery::mock(ChangelogService::class)->makePartial();
            $service->shouldReceive('getFilePath')->with('central')->andReturn($fixture);

            self::assertSame(['Confirmed release note'], $service->getEntries('central', status: 'verified')->pluck('title')->all());
            self::assertSame(['Awaiting verification'], $service->getEntries('central', status: 'unverified')->pluck('title')->all());

            $stats = $service->getStats('central');
            self::assertSame(1, $stats['verified']);
            self::assertSame(1, $stats['unverified']);
            self::assertSame(2, $stats['total']);
        } finally {
            unlink($fixture);
        }
    }

    public function test_filter_by_search_query(): void
    {
        $results = $this->service->getEntries('insure360', search: 'commission');
        self::assertNotEmpty($results);

        foreach ($results as $entry) {
            $matched = str_contains(strtolower($entry['title']), 'commission')
                || str_contains(strtolower($entry['description']), 'commission')
                || str_contains(strtolower($entry['category']), 'commission')
                || str_contains(strtolower($entry['impact'] ?? ''), 'commission');
            self::assertTrue($matched);
        }
    }

    public function test_filter_by_category(): void
    {
        $categories = $this->service->getCategories('insure360');
        self::assertNotEmpty($categories);

        $category = array_key_first($categories);
        $results = $this->service->getEntries('insure360', category: $category);

        self::assertNotEmpty($results);
        self::assertTrue($results->every(fn (array $e) => $e['category'] === $category));
    }

    public function test_filter_by_year(): void
    {
        $years = $this->service->getYears('central');
        self::assertContains('2026', $years);
        self::assertContains('2024', $years);

        $results2026 = $this->service->getEntries('central', date: '2026');
        self::assertNotEmpty($results2026);
        self::assertTrue($results2026->every(fn (array $e) => str_starts_with($e['date'], '2026')));
    }
}
