<?php

declare(strict_types=1);

namespace Modules\Filament\Actions\Resources;

use Filament\Actions\Action;

class PreviousAction extends Action
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->hiddenLabel()
            ->icon('ri-arrow-left-line')
            ->outlined()
            ->tooltip(__('filament-infrastructure::labels.previous', ['record_title' => $this->getRecordTitle()]));
    }

    public static function getDefaultName(): ?string
    {
        return 'previous';
    }
}
