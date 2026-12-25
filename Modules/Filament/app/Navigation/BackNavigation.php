<?php

declare(strict_types=1);

namespace Modules\Filament\Navigation;

use Filament\Actions\Action;
use Filament\Pages\Page;
use Modules\Filament\Actions\Resources\BackAction;

/**
 * The global Back button follows the browser's Livewire SPA history.
 *
 * PHP must not guess the prior page from the HTTP Referer: wire:navigate
 * visits do not issue a fresh page request. The Blade hook provides a
 * history-aware action, with no forced dashboard/listing destination.
 */
final class BackNavigation
{
    public function shouldRender(?object $page): bool
    {
        if (! $page instanceof Page) {
            return false;
        }

        // Respect workflow pages with an explicit Back/Return action.
        foreach ($page->getCachedHeaderActions() as $action) {
            if ($action instanceof BackAction
                || ($action instanceof Action && str_starts_with($action->getName(), 'back'))) {
                return false;
            }
        }

        return true;
    }
}
