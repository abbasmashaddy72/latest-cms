<?php

declare(strict_types=1);

namespace Modules\CMS\Filament\Concerns;

use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Livewire\Attributes\Locked;
use LogicException;
use Modules\CMS\Models\Category;
use Modules\CMS\Models\Page;
use Modules\CMS\Models\Post;
use Modules\CMS\Models\ReusableSection;
use Modules\CMS\Services\ContentLifecycle;
use Modules\CMS\Services\ContentPreview;

trait HasContentHistory
{
    #[Locked]
    public ?string $cmsRevision = null;

    public function hasDatabaseTransactions(): bool
    {
        return true;
    }

    protected function previewAction(): Action
    {
        return Action::make('preview_saved_content')
            ->label(__('cms::actions.preview_saved_content'))
            ->icon('heroicon-o-eye')
            ->url(fn (): string => app(ContentPreview::class)->url($this->contentRecord()))
            ->openUrlInNewTab();
    }

    protected function recoverPublishingAction(): Action
    {
        return Action::make('recover_publication_modal')
            ->label(__('cms::actions.recover_publication'))
            ->visible(fn (): bool => (bool) $this->contentRecord()->getAttribute('publishing_error'))
            ->requiresConfirmation()
            ->modalDescription(__('cms::actions.recover_publication_modal.description'))
            ->schema([
                Textarea::make('reason')
                    ->label(__('cms::labels.has_content_reason'))
                    ->required()
                    ->minLength(10)
                    ->maxLength(500),
            ])
            ->action(function (array $data): void {
                app(ContentLifecycle::class)->recover($this->contentRecord(), $data['reason']);
                $this->fillForm();
                $this->cmsRevision = app(ContentLifecycle::class)->revision($this->contentRecord());
            });
    }

    protected function historyAction(): Action
    {
        return Action::make('restore_content_version_modal')
            ->label(__('cms::actions.restore_version'))
            ->icon('heroicon-o-clock')
            ->requiresConfirmation()
            ->modalDescription(__('cms::actions.restore_content_version_modal.description'))
            ->schema([
                Select::make('version_id')
                    ->label(__('cms::labels.version'))
                    ->required()
                    ->options(fn (): array => app(ContentLifecycle::class)->versions($this->contentRecord())),
            ])
            ->action(function (array $data): void {
                app(ContentLifecycle::class)->restore($this->contentRecord(), (int) $data['version_id']);
                $this->fillForm();
                $this->cmsRevision = app(ContentLifecycle::class)->revision($this->contentRecord());
            });
    }

    private function contentRecord(): Page|Post|Category|ReusableSection
    {
        $record = $this->getRecord();

        if (! $record instanceof Page && ! $record instanceof Post && ! $record instanceof Category && ! $record instanceof ReusableSection) {
            throw new LogicException('A CMS content record is required for this lifecycle operation.');
        }

        return $record;
    }
}
