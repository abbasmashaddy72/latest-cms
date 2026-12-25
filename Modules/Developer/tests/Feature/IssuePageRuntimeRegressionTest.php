<?php

declare(strict_types=1);

namespace Modules\Developer\Tests\Feature;

use Livewire\Livewire;
use Modules\Developer\Filament\Central\Resources\IssueResource\Pages\ViewIssue;
use Modules\Developer\Models\Issue;
use Modules\Tenant\Models\Tenant;
use Tests\Support\FilamentRuntimeTestCase;
use Tests\Support\TestRecordSeeder;

class IssuePageRuntimeRegressionTest extends FilamentRuntimeTestCase
{
    public function test_issue_detail_renders_and_refreshes_without_delivery_or_analysis_rows(): void
    {
        $this->enterPanel('central');
        $record = Issue::query()
            ->create([
                'fingerprint' => hash('sha256', 'p0-empty-delivery-issue'),
                'kind' => 'exception',
                'severity' => 'error',
                'module' => 'developer',
                'release' => 'test',
                'operation' => 'p0.empty_issue',
                'evidence' => [],
                'first_seen_at' => now(),
                'last_seen_at' => now(),
            ]);

        Livewire::test(ViewIssue::class, ['record' => $record->getRouteKey()])
            ->assertSuccessful()
            ->assertSee('No email deliveries recorded.')
            ->call('$refresh')
            ->assertSuccessful()
            ->assertSee('No email deliveries recorded.');
    }

    public function test_issue_view_resolves_tenant_company_without_copying_it_into_issue_evidence(): void
    {
        $this->enterPanel('central');
        $tenant = TestRecordSeeder::create(Tenant::class, ['company_name' => 'P0 Tenant Company']);
        $issue = Issue::query()
            ->create([
                'fingerprint' => hash('sha256', 'p0-tenant-attribution'),
                'kind' => 'exception',
                'severity' => 'error',
                'module' => 'inmotor',
                'tenant_key' => $tenant->id,
                'release' => 'test',
                'operation' => 'p0.tenant_error',
                'evidence' => [],
                'first_seen_at' => now(),
                'last_seen_at' => now(),
            ]);

        Livewire::test(ViewIssue::class, ['record' => $issue->getRouteKey()])->assertSuccessful()->assertSee('P0 Tenant Company');
        self::assertSame([], $issue->fresh()->evidence);
    }

    public function test_issue_action_modal_presentation_does_not_evaluate_unmounted_form_data(): void
    {
        $this->enterPanel('central');

        foreach ([
            ViewIssue::reviewDeliveryAction(),
            ViewIssue::reviewAnalysisAction(),
            ViewIssue::remediateAction(),
            ViewIssue::analyzeAction(),
        ] as $action) {
            self::assertSame($action->getName() === 'resolve_drawer', $action->isModalSlideOver(), $action->getName());
        }
    }
}
