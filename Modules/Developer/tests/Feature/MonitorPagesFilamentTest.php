<?php

declare(strict_types=1);

namespace Modules\Developer\Tests\Feature;

use DOMDocument;
use DOMXPath;
use Livewire\Livewire;
use Modules\Developer\Enums\OperationalStatusEnum;
use Modules\Developer\Filament\Central\Pages\ArchitectureCompliance;
use Modules\Developer\Filament\Central\Pages\HorizonMonitor;
use Modules\Developer\Filament\Central\Pages\Operations;
use Modules\Developer\Filament\Central\Pages\ScheduleMonitor;
use Modules\Developer\Models\ComplianceRun;
use Modules\Developer\Services\ArchitectureAnalyzer;
use Modules\Developer\Services\HorizonMonitorData;
use Modules\Developer\Services\OperationalHealth;
use Modules\Filament\Widgets\StatisticsOverview;
use Modules\Security\Filament\Central\Pages\SecurityOperations;
use Modules\Security\Services\SecurityRetention;
use Tests\Support\FilamentRuntimeTestCase;

class MonitorPagesFilamentTest extends FilamentRuntimeTestCase
{
    public function test_compliance_verdict_freshness_and_coverage_are_native_statistics(): void
    {
        $this->enterPanel('central');
        ComplianceRun::create([
            'source_hash' => str_repeat('a', 64),
            'analyzer_version' => ArchitectureAnalyzer::VERSION,
            'created_at' => now()->subDays(5),
            'report' => [
                'verdict' => 'blocking_findings',
                'blocking_count' => 2,
                'findings' => [],
                'categories' => [],
                'requirement_coverage' => [
                    'row_count' => 12,
                    'original_r_count' => 4,
                    'original_b_count' => 8,
                    'current_verified_count' => 3,
                    'status_counts' => ['blocked' => 2, 'verified' => 3],
                ],
            ],
        ]);
        $component = Livewire::test(ArchitectureCompliance::class)
            ->assertSuccessful()
            ->assertSeeLivewire(StatisticsOverview::class)
            ->assertSee('fi-wi-stats-overview-stat', escape: false)
            ->assertSee(OperationalStatusEnum::labelFor('blocking_findings'))
            ->assertSee(__('developer::blade.scan_outdated_notice'))
            ->assertSee(__('developer::dashboard.statistics.current_verified_count'))
            ->assertSee('fi-color-danger', escape: false)
            ->assertSee('fi-color-warning', escape: false);
        foreach (['scan_verdict_label', 'scan_total_findings_label', 'scan_blocking_findings_label', 'evidence_status_heading'] as $key) {
            $this->assertNativeStatistic($component->html(), __('developer::blade.' . $key));
        }
        $this->logOutPanel();
        $component->call('$refresh')->assertForbidden();
    }

    public function test_health_and_horizon_summaries_use_native_stats_and_keep_technical_details(): void
    {
        $this->enterPanel('central');
        $this->mock(OperationalHealth::class)
            ->shouldReceive('snapshot')
            ->andReturn([
                'queue' => ['status' => 'unknown', 'reason' => 'No verified worker heartbeat.'],
                'horizon' => [
                    'status' => 'paused',
                    'masters' => 1,
                    'worker_processes' => 0,
                ],
                'incidents' => 4,
                'php' => 'Fixture runtime metadata',
            ]);
        Livewire::test(Operations::class)
            ->assertSuccessful()
            ->assertSeeLivewire(StatisticsOverview::class)
            ->assertSee('fi-wi-stats-overview-stat', escape: false)
            ->assertSee('No verified worker heartbeat.')
            ->assertSee('Fixture runtime metadata');
        $this->mock(HorizonMonitorData::class)
            ->shouldReceive('snapshot')
            ->with('overview')
            ->andReturn([
                'measured_at' => now()->toIso8601String(),
                'error' => null,
                'rows' => [],
                'stats' => [
                    'status' => 'paused',
                    'masters' => 1,
                    'processes' => 0,
                    'paused' => 1,
                    'jobs_per_minute' => 0,
                    'max_wait' => 0,
                    'max_wait_queue' => 'default',
                    'recent_jobs' => 0,
                    'pending_jobs' => 0,
                    'failed_jobs' => 0,
                    'supervisors' => 1,
                ],
            ]);
        $horizon = Livewire::test(HorizonMonitor::class)
            ->assertSuccessful()
            ->assertSeeLivewire(StatisticsOverview::class)
            ->assertSee(OperationalStatusEnum::labelFor('paused'))
            ->assertSee('fi-wi-stats-overview-stat', escape: false);
        $this->assertNativeStatistic($horizon->html(), __('developer::dashboard.monitor.status'));
    }

    public function test_security_retention_counts_use_native_statistics(): void
    {
        $this->enterPanel('central');
        $this->mock(SecurityRetention::class)->shouldReceive('preview')->andReturn(['eligible' => 7, 'protected' => 3]);
        Livewire::test(SecurityOperations::class)
            ->assertSuccessful()
            ->assertSeeLivewire(StatisticsOverview::class)
            ->assertSee(__('security::dashboard.statistics.protected_events'))
            ->assertSee('fi-wi-stats-overview-stat', escape: false);
    }

    public function test_schedule_tabs_and_refresh_execute_authorization_without_running_a_schedule(): void
    {
        $this->enterPanel('central');
        $component = Livewire::test(ScheduleMonitor::class)->assertSuccessful();

        foreach (['history', 'commands', 'schedules'] as $tab) {
            $component->set('activeTab', $tab)
                ->assertSet('activeTab', $tab)
                ->assertSuccessful()
                ->assertDontSee('@js(', false);
            self::assertNull($component->instance()->getTable()->getHeader());
            $html = $component->html();
            $tabsPosition = strpos($html, 'fi-tabs');
            $tablePosition = strpos($html, 'fi-ta-ctn');
            self::assertNotFalse($tabsPosition);
            self::assertNotFalse($tablePosition);
            self::assertLessThan($tablePosition, $tabsPosition, 'Schedule tabs must render above the table card.');
        }

        $component->callAction('refresh')->assertHasNoFormErrors();
    }

    public function test_changing_datasets_resets_stale_search_sort_filters_and_pagination(): void
    {
        $this->enterPanel('central');
        $component = Livewire::test(ScheduleMonitor::class)
            ->set('tableSearch', 'not-present-in-history')
            ->set('tableSort', 'name:asc')
            ->set('tableFilters.module.value', 'developer')
            ->call('gotoPage', 3)
            ->set('activeTab', 'history')
            ->assertSet('tableSearch', '')
            ->assertSet('tableSort', null)
            ->assertSet('tableColumnSearches', [])
            ->assertSet('tableFilters.module.value', null)
            ->assertSuccessful();
        self::assertSame(1, $component->instance()->getTablePage());
        self::assertNotNull($component->instance()->getTable()->getColumn('started_at'));
    }

    public function test_tab_updates_recheck_current_authorization(): void
    {
        $this->enterPanel('central');
        $component = Livewire::test(ScheduleMonitor::class)->assertSuccessful();
        $this->logOutPanel();
        $component->set('activeTab', 'history')->assertForbidden();
    }

    public function test_unknown_monitor_tab_is_rejected(): void
    {
        $this->enterPanel('central');
        Livewire::test(ScheduleMonitor::class)->call('selectTab', 'unregistered-tab')->assertNotFound();
        Livewire::test(ScheduleMonitor::class)->set('activeTab', 'unregistered-tab')->assertUnprocessable();
    }

    private function assertNativeStatistic(string $html, string $label): void
    {
        $document = new DOMDocument;
        @$document->loadHTML('<?xml encoding="utf-8" ?>' . $html);
        $xpath = new DOMXPath($document);
        $labels = [];
        foreach ($xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " fi-wi-stats-overview-stat ")]') as $card) {
            foreach ($xpath->query('.//*[contains(concat(" ", normalize-space(@class), " "), " fi-wi-stats-overview-stat-label ")]', $card) as $caption) {
                $labels[] = trim($caption->textContent);
            }
        }
        self::assertContains($label, $labels, 'The summary must render inside a native Stat, rather than a Section/badge.');
    }
}
