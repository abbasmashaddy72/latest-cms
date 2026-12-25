<?php

declare(strict_types=1);

namespace Modules\CMS\Filament\Concerns;

use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Locked;
use Modules\CMS\Enums\StatusEnum;
use Modules\CMS\Services\ContentDrafts;

trait EditsDrafts
{
    #[Locked]
    public int $draftRevision = 0;

    public function save(bool $shouldRedirect = true, bool $shouldSendSavedNotification = true): void
    {
        $this->authorizeAccess();
        $state = $this->form->getState(shouldCallHooksBefore: false);
        $record = $this->getRecord()
            ->getConnection()
            ->transaction(function () use ($state): Model {
                $record = $this->getRecord();
                $revision = $this->draftRevision;

                foreach ($this->otherLocaleData as $locale => $localeState) {
                    $record = app(ContentDrafts::class)->save($record, $localeState, $revision, $locale);
                    $revision = (int) $record->draft_revision;
                }

                return app(ContentDrafts::class)->save($record, $state, $revision, $this->activeLocale ?? app()->getLocale());
            });
        $this->otherLocaleData = [];
        $this->record = $record;
        $this->draftRevision = (int) $record->draft_revision;
        $this->form->fill($this->localizeDraft($record->draft_payload, $this->activeLocale ?? app()->getLocale()));
        $this->rememberData();

        if ($shouldSendSavedNotification) {
            Notification::make()
                ->title(__('cms::notifications.draft_saved_label'))
                ->success()
                ->send();
        }
    }

    public function getSubheading(): ?string
    {
        return __('cms::labels.website.live_status') . ': ' . (StatusEnum::tryFrom(strtolower((string) $this->getRecord()->status))?->getLabel() ?? __('cms::labels.website.unknown'))
            . ($this->getRecord()->draft_payload !== null ? ' · ' . __('cms::labels.website.saved_draft') : '');
    }

    public function updatedActiveLocale(string $newActiveLocale): void
    {
        if (blank($this->oldActiveLocale)) {
            return;
        }
        $state = $this->data ?? [];
        $this->otherLocaleData[$this->oldActiveLocale] = $state;
        $state = $this->otherLocaleData[$newActiveLocale] ?? $this->localizeDraft(app(ContentDrafts::class)->state($this->getRecord()), $newActiveLocale);
        $this->form->fill($state);
    }

    protected function fillForm(): void
    {
        $this->activeLocale ??= app()->getLocale();
        $this->draftRevision = (int) $this->getRecord()->draft_revision;
        $this->form->fill($this->localizeDraft(app(ContentDrafts::class)->state($this->getRecord()), $this->activeLocale));
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $record = $this->getRecord();
        $this->draftRevision = (int) $record->draft_revision;
        $state = app(ContentDrafts::class)->state($record);

        return $this->localizeDraft($state, $this->activeLocale ?? app()->getLocale());
    }

    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()->label(__('cms::actions.website.save_draft'));
    }

    protected function publishDraftAction(): Action
    {
        return Action::make('publish_draft_modal')
            ->label(__('cms::actions.website.publish'))
            ->icon('heroicon-o-globe-alt')
            ->color('success')
            ->requiresConfirmation()
            ->action(function (): void {
                try {
                    $this->record = $this->getRecord()
                        ->getConnection()
                        ->transaction(function () {
                            $this->save(false, false);

                            return app(ContentDrafts::class)->publish($this->getRecord(), $this->draftRevision);
                        });
                } catch (\Throwable $e) {
                    $this->draftRevision = (int) ($this->getRecord()->fresh()?->draft_revision ?? $this->draftRevision);

                    throw $e;
                }
                $this->fillForm();
                Notification::make()
                    ->title(__('cms::notifications.edits_published_label'))
                    ->success()
                    ->send();
            });
    }

    protected function unpublishAction(): Action
    {
        return Action::make('unpublish_modal')
            ->label(__('cms::actions.website.unpublish'))
            ->color('warning')
            ->requiresConfirmation()
            ->visible(fn () => strtolower((string) $this->getRecord()->status) === 'published')
            ->action(function (): void {
                app(ContentDrafts::class)->authorize($this->getRecord());
                $this->getRecord()->forceFill(['status' => 'unpublished'])->save();
                $this->fillForm();
                Notification::make()
                    ->title(__('Page unpublished'))
                    ->success()
                    ->send();
            });
    }

    private function localizeDraft(array $state, string $locale): array
    {
        foreach (['title', 'message', 'description', 'button_text', 'url'] as $field) {
            if (is_array($state[$field] ?? null)) {
                $state[$field] = $state[$field][$locale] ?? $state[$field][config('app.fallback_locale', 'en')] ?? reset($state[$field]) ?: '';
            }
        }

        if (isset($state['sections'])) {
            $state['sections'] = array_map(fn ($section) => $this->localizeDraft($section, $locale), $state['sections']);
        }

        if (isset($state['seoMeta'])) {
            $state['seoMeta'] = $this->localizeDraft($state['seoMeta'], $locale);
        }

        foreach (['blocks', 'items'] as $list) {
            if (isset($state[$list])) {
                $state[$list] = array_map(fn ($item) => $this->localizeDraft($item, $locale), $state[$list]);
            }
        }

        return $state;
    }
}
