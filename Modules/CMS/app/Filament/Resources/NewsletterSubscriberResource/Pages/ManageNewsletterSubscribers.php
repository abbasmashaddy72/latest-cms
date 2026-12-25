<?php

declare(strict_types=1);

namespace Modules\CMS\Filament\Resources\NewsletterSubscriberResource\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Modules\CMS\Filament\Resources\NewsletterSubscriberResource;
use Modules\Filament\Resources\Pages\Concerns\HasResourcePageTitle;
use Modules\Filament\Tables\HasScopedResizableColumns;

class ManageNewsletterSubscribers extends ManageRecords
{
    use HasResourcePageTitle;
    use HasScopedResizableColumns;

    protected static string $resource = NewsletterSubscriberResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
