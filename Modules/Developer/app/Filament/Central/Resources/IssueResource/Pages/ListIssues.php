<?php

declare(strict_types=1);

namespace Modules\Developer\Filament\Central\Resources\IssueResource\Pages;

use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;
use Modules\Developer\Filament\Central\Resources\IssueResource;
use Modules\Developer\Models\Issue;
use Modules\Filament\Resources\Pages\Concerns\HasResourcePageTitle;
use Modules\Filament\Tables\HasScopedResizableColumns;

class ListIssues extends ListRecords
{
    use HasResourcePageTitle;
    use HasScopedResizableColumns;

    /** @var list<string> */
    private const UNRESOLVED_STATUSES = [
        'open',
        'regression',
        'escalated',
        'acknowledged',
        'investigating',
        'fix_proposed',
    ];

    protected static string $resource = IssueResource::class;

    public function getTabs(): array
    {
        $counts = Issue::query()
            ->selectRaw('status, COUNT(*) AS aggregate')
            ->groupBy('status')
            ->pluck('aggregate', 'status');

        $totalCount = (int) $counts->sum();
        $unresolvedCount = (int) $counts->only(self::UNRESOLVED_STATUSES)->sum();
        $resolvedCount = (int) ($counts['fixed'] ?? 0);
        $ignoredCount = (int) ($counts['ignored'] ?? 0);

        return [
            'all' => Tab::make(__('developer::tabs.issues_all'))
                ->icon('heroicon-o-squares-2x2')
                ->badge($totalCount),
            'unresolved' => Tab::make(__('developer::tabs.issues_unresolved'))
                ->icon('heroicon-o-exclamation-circle')
                ->badge($unresolvedCount)
                ->badgeColor($unresolvedCount > 0 ? 'warning' : 'gray')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereIn('status', self::UNRESOLVED_STATUSES)),
            'resolved' => Tab::make(__('developer::tabs.issues_resolved'))
                ->icon('heroicon-o-check-circle')
                ->badge($resolvedCount)
                ->badgeColor('success')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'fixed')),
            'ignored' => Tab::make(__('developer::tabs.issues_ignored'))
                ->icon('heroicon-o-eye-slash')
                ->badge($ignoredCount)
                ->badgeColor('gray')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', 'ignored')),
        ];
    }
}
