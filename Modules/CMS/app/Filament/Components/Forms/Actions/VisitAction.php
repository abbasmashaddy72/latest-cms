<?php

declare(strict_types=1);

namespace Modules\CMS\Filament\Components\Forms\Actions;

use Filament\Actions\Action;
use Modules\CMS\Models\Category;
use Modules\CMS\Models\Page;
use Modules\CMS\Models\Post;
use Modules\CMS\Models\ReusableSection;

class VisitAction extends Action
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->label(__('cms::actions.visit_public_url'))
            ->color('success')
            ->icon('ri-external-link-line')
            ->url(fn (Page|Post|Category|ReusableSection $record): string => $record->getPublicUrl())
            ->openUrlInNewTab()
            ->hidden(static function (Page|Post|Category|ReusableSection $record): bool {
                return $record->trashed();
            });
    }

    public static function getDefaultName(): ?string
    {
        return 'visitPublicUrl';
    }
}
