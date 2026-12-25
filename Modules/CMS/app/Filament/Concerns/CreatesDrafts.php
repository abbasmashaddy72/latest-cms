<?php

declare(strict_types=1);

namespace Modules\CMS\Filament\Concerns;

use Filament\Actions\Action;
use Illuminate\Database\Eloquent\Model;
use Modules\CMS\Services\ContentDrafts;

trait CreatesDrafts
{
    protected function handleRecordCreation(array $data): Model
    {
        $class = static::getModel();

        return app(ContentDrafts::class)->save(new $class, $data, 0, $this->activeLocale ?? app()->getLocale());
    }

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->label(__('cms::actions.website.save_draft'));
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
