<?php

declare(strict_types=1);

namespace Modules\Filament\Pages;

use BackedEnum;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;
use Modules\Filament\Concerns\HasNavigationTitle;
use Modules\Filament\Services\ChangelogService;

abstract class AbstractChangelogPage extends Page
{
    use HasNavigationTitle;

    public string $activeTab = 'central';

    public bool $showTabs = false;

    #[Url(as: 'q')]
    public string $search = '';

    #[Url(as: 'status')]
    public string $statusFilter = 'all';

    #[Url(as: 'category')]
    public string $categoryFilter = 'all';

    #[Url(as: 'year')]
    public string $yearFilter = 'all';

    public int $perPage = 15;

    public int $page = 1;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-newspaper';

    protected static ?int $navigationSort = 99;

    protected static ?string $slug = 'changelog';

    protected string $view = 'filament-infrastructure::pages.changelog';

    public static function getNavigationLabel(): string
    {
        return __('filament-infrastructure::navigations.changelog');
    }

    public static function getNavigationGroup(): ?string
    {
        return null;
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatedCategoryFilter(): void
    {
        $this->resetPage();
    }

    public function updatedYearFilter(): void
    {
        $this->resetPage();
    }

    public function resetPage(): void
    {
        $this->page = 1;
    }

    public function resetFilters(): void
    {
        $this->search = '';
        $this->statusFilter = 'all';
        $this->categoryFilter = 'all';
        $this->yearFilter = 'all';
        $this->resetPage();
    }

    public function loadMore(): void
    {
        $this->perPage += 15;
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
    public function getEntriesProperty(): Collection
    {
        return app(ChangelogService::class)->getEntries(
            type: $this->activeTab,
            search: $this->search ?: null,
            status: $this->statusFilter,
            category: $this->categoryFilter,
            date: $this->yearFilter !== 'all' ? $this->yearFilter : null,
        );
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function getPaginatedEntriesProperty(): Collection
    {
        return $this->entries->take($this->perPage);
    }

    public function hasMoreEntries(): bool
    {
        return $this->entries->count() > $this->perPage;
    }

    /**
     * @return array<string, string>
     */
    public function getCategoriesProperty(): array
    {
        return app(ChangelogService::class)->getCategories($this->activeTab);
    }

    /**
     * @return array<string, string>
     */
    public function getYearsProperty(): array
    {
        return app(ChangelogService::class)->getYears($this->activeTab);
    }

    /**
     * @return array{total: int, verified: int, unverified: int}
     */
    public function getStatsProperty(): array
    {
        return app(ChangelogService::class)->getStats($this->activeTab);
    }

    public function canAccessDeveloperTab(): bool
    {
        return false;
    }
}
