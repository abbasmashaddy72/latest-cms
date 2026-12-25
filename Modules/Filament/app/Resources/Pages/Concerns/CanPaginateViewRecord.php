<?php

declare(strict_types=1);

namespace Modules\Filament\Resources\Pages\Concerns;

use Filament\Actions\Action;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Filament\Actions\Resources\NextAction;
use Modules\Filament\Actions\Resources\PreviousAction;

trait CanPaginateViewRecord
{
    /**
     * Returns the actions to be displayed in the header.
     *
     * Merges the default header actions with additional
     * navigation actions such as Previous and Next.
     */
    protected function getHeaderActions(): array
    {
        return array_merge($this->getDefaultHeaderActions(), [
            PreviousAction::make(),
            NextAction::make(),
        ]);
    }

    /**
     * Configures an action based on its type (Previous, Next, or other).
     */
    protected function configureAction(Action $action): void
    {
        $this->configureActionRecord($action);
        match (true) {
            $action instanceof PreviousAction => $this->configurePreviousAction($action),
            $action instanceof NextAction => $this->configureNextAction($action),
            default => parent::configureAction($action),
        };
    }

    /**
     * Sets the URL for the next record or disables the action if none.
     */
    protected function configureNextAction(Action $action): void
    {
        $nextRecord = $this->getNextRecord();

        if ($nextRecord) {
            $action->url(fn (): string => static::getResource()::getUrl(static::getResourcePageName(), ['record' => $nextRecord]));
        } else {
            $action->disabled()
                ->color('gray');
        }
    }

    /**
     * Sets the URL for the previous record or disables the action if none.
     */
    protected function configurePreviousAction(Action $action): void
    {
        $previousRecord = $this->getPreviousRecord();

        if ($previousRecord) {
            $action->url(fn (): string => static::getResource()::getUrl(static::getResourcePageName(), ['record' => $previousRecord]));
        } else {
            $action->disabled()
                ->color('gray');
        }
    }

    /**
     * Retrieves the next record by finding the nearest higher ID.
     */
    protected function getNextRecord(): ?Model
    {
        $query = static::getResource()::getEloquentQuery();

        if (in_array(SoftDeletes::class, class_uses_recursive(static::getModel()), true)) {
            $query->withoutTrashed();
        }

        return $query->where('id', '>', $this->getRecord()->getKey())->orderBy('id', 'asc')->first();
    }

    /**
     * Retrieves the previous record by finding the nearest lower ID.
     */
    protected function getPreviousRecord(): ?Model
    {
        $query = static::getResource()::getEloquentQuery();

        if (in_array(SoftDeletes::class, class_uses_recursive(static::getModel()), true)) {
            $query->withoutTrashed();
        }

        return $query->where('id', '<', $this->getRecord()->getKey())->orderBy('id', 'desc')->first();
    }
}
