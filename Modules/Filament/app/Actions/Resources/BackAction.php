<?php

declare(strict_types=1);

namespace Modules\Filament\Actions\Resources;

use Filament\Actions\Action;

/** Shared navigation action; caller supplies a safe, panel-local destination URL. */
class BackAction extends Action
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->label(__('filament-infrastructure::actions.back'))
            ->icon('heroicon-o-arrow-left')
            ->color('gray');
    }

    public static function getDefaultName(): ?string
    {
        return 'back';
    }
}
