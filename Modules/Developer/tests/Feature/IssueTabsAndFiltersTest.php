<?php

declare(strict_types=1);

namespace Modules\Developer\Tests\Feature;

use Livewire\Livewire;
use Modules\Developer\Filament\Central\Resources\IssueResource\Pages\ListIssues;
use Modules\Developer\Models\Issue;
use Tests\Support\FilamentRuntimeTestCase;

class IssueTabsAndFiltersTest extends FilamentRuntimeTestCase
{
    public function test_issue_tabs_and_developer_preset_filters_query_matching_incidents(): void
    {
        $this->enterPanel('central');

        $criticalOpen = Issue::create([
            'fingerprint' => str_repeat('a', 64),
            'kind' => 'exception',
            'severity' => 'critical',
            'module' => 'developer',
            'release' => 'fixture',
            'operation' => 'critical.unhandled',
            'status' => 'open',
            'occurrences' => 3,
            'evidence' => [],
            'first_seen_at' => now()->subHours(2),
            'last_seen_at' => now()->subHour(),
        ]);

        $perfRegression = Issue::create([
            'fingerprint' => str_repeat('b', 64),
            'kind' => 'performance',
            'severity' => 'warning',
            'module' => 'incore',
            'release' => 'fixture',
            'operation' => 'slow.query',
            'status' => 'regression',
            'occurrences' => 2,
            'evidence' => [],
            'first_seen_at' => now()->subDays(3),
            'last_seen_at' => now()->subHours(30),
        ]);

        $resolvedError = Issue::create([
            'fingerprint' => str_repeat('c', 64),
            'kind' => 'failure',
            'severity' => 'error',
            'module' => 'ai',
            'release' => 'fixture',
            'operation' => 'resolved.failure',
            'status' => 'fixed',
            'occurrences' => 1,
            'evidence' => [],
            'first_seen_at' => now()->subDays(4),
            'last_seen_at' => now()->subDays(4),
        ]);

        $ignoredIssue = Issue::create([
            'fingerprint' => str_repeat('d', 64),
            'kind' => 'log',
            'severity' => 'debug',
            'module' => 'base',
            'release' => 'fixture',
            'operation' => 'ignored.notice',
            'status' => 'ignored',
            'occurrences' => 1,
            'evidence' => [],
            'first_seen_at' => now()->subDays(2),
            'last_seen_at' => now()->subDays(2),
        ]);

        $list = Livewire::test(ListIssues::class)
            ->assertSuccessful()
            ->assertCanSeeTableRecords([$criticalOpen, $perfRegression, $resolvedError, $ignoredIssue]);

        self::assertSame(['all', 'unresolved', 'resolved', 'ignored'], array_keys($list->instance()->getTabs()));

        $list->set('activeTab', 'unresolved')
            ->assertCanSeeTableRecords([$criticalOpen, $perfRegression])
            ->assertCanNotSeeTableRecords([$resolvedError, $ignoredIssue]);

        $list->set('activeTab', 'resolved')
            ->assertCanSeeTableRecords([$resolvedError])
            ->assertCanNotSeeTableRecords([$criticalOpen, $perfRegression, $ignoredIssue]);

        $list->set('activeTab', 'ignored')
            ->assertCanSeeTableRecords([$ignoredIssue])
            ->assertCanNotSeeTableRecords([$criticalOpen, $perfRegression, $resolvedError]);

        $list->set('activeTab', 'all')
            ->filterTable('preset', 'resolved')
            ->assertCanSeeTableRecords([$resolvedError])
            ->assertCanNotSeeTableRecords([$criticalOpen, $perfRegression, $ignoredIssue]);

        $list->filterTable('preset', 'unresolved')
            ->assertCanSeeTableRecords([$criticalOpen, $perfRegression])
            ->assertCanNotSeeTableRecords([$resolvedError, $ignoredIssue]);

        $list
            ->filterTable('preset', 'critical')
            ->assertCanSeeTableRecords([$criticalOpen])
            ->assertCanNotSeeTableRecords([$perfRegression, $resolvedError, $ignoredIssue]);

        $list->filterTable('preset', 'performance')
            ->assertCanSeeTableRecords([$perfRegression])
            ->assertCanNotSeeTableRecords([$criticalOpen, $resolvedError, $ignoredIssue]);

        $list->filterTable('preset', 'recent_errors')
            ->assertCanSeeTableRecords([$criticalOpen])
            ->assertCanNotSeeTableRecords([$perfRegression, $resolvedError, $ignoredIssue]);

        $list->filterTable('preset', 'high_severity')
            ->assertCanSeeTableRecords([$criticalOpen, $resolvedError])
            ->assertCanNotSeeTableRecords([$perfRegression, $ignoredIssue]);
    }
}
