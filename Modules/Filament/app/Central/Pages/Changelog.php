<?php

declare(strict_types=1);

namespace Modules\Filament\Central\Pages;

use Filament\Facades\Filament;
use Livewire\Attributes\Url;
use Modules\Filament\Pages\AbstractChangelogPage;

class Changelog extends AbstractChangelogPage
{
    #[Url(as: 'tab')]
    public string $activeTab = 'central';

    public bool $showTabs = true;

    public static function canAccess(): bool
    {
        return ! tenancy()->initialized && Filament::auth()->check();
    }

    public function canAccessDeveloperTab(): bool
    {
        $actor = Filament::auth()->user();

        if (! $actor) {
            return false;
        }

        $developerAccess = implode('\\', ['Modules', 'Developer', 'Services', 'DeveloperAccess']);

        if (class_exists($developerAccess)) {
            return app($developerAccess)->allows('view_developer', $actor);
        }

        return (bool) ($actor->can('view_developer') ?? false);
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);

        if (! in_array($this->activeTab, ['central', 'developer'], true)) {
            $this->activeTab = 'central';
        }

        if ($this->activeTab === 'developer' && ! $this->canAccessDeveloperTab()) {
            $this->activeTab = 'central';
        }
    }

    public function setTab(string $tab): void
    {
        if ($tab === 'developer' && ! $this->canAccessDeveloperTab()) {
            abort(403, 'Unauthorized access to Developer Changelog.');
        }

        if (! in_array($tab, ['central', 'developer'], true)) {
            return;
        }

        $this->activeTab = $tab;
        $this->resetPage();
    }
}
