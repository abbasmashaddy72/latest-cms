<?php

declare(strict_types=1);

namespace Modules\Filament\Pages;

use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Illuminate\Validation\ValidationException;
use Modules\Base\Settings\SettingsContextResolver;
use Modules\Base\Settings\SettingsScope;
use Modules\Filament\Settings\SettingsFieldFactory;
use Modules\Filament\Settings\SettingsRegistry;
use Modules\Filament\Settings\SettingsSection;

/** @property-read Schema $form */
abstract class SettingsPage extends Page
{
    public ?array $data = [];

    protected string $view = 'filament-infrastructure::pages.settings';

    /** Request-local snapshots; Livewire does not hydrate protected properties. */
    private ?array $visibleSections = null;

    private array $editableSections = [];

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        $state = [];

        foreach ($this->sections() as $section) {
            $state[$section->key] = app($section->settingsClass)->toArray();
        }
        $this->form->fill($state);
    }

    public function form(Schema $form): Schema
    {
        $tabs = [];

        $sections = $this->sections();

        foreach ($sections as $section) {
            if ($section->key === 'look_and_feel' && isset($sections['theme'])) {
                continue;
            }
            $combined = $section->key === 'theme' && isset($sections['look_and_feel']);
            $members = $combined ? [$section, $sections['look_and_feel']] : [$section];
            $schema = [];

            foreach ($members as $member) {
                $fields = $member->fields ? ($member->fields)() : app(SettingsFieldFactory::class)->fields($member->settingsClass);
                $schema[] = Group::make([...$fields, ...($member->actions ? ($member->actions)() : [])])
                    ->statePath($member->key)
                    ->disabled(fn (): bool => ! $this->canEditSection($member))
                    ->columnSpanFull();
            }
            $schema[] = Actions::make([
                Action::make('save_section_' . $section->key)
                    ->label($combined ? __('filament-infrastructure::actions.save_theme_appearance_label') : __('filament-infrastructure::actions.save_section', ['section' => $section->label]))
                    ->visible(fn (): bool => $this->canEditSection($section) && (! $combined || $this->canEditSection($sections['look_and_feel'])))
                    ->action(fn () => $this->saveSection($section->key)),
            ])->columnSpanFull();
            $tabs[] = Tab::make($combined ? __('filament-infrastructure::tabs.theme_appearance') : $section->label)
                ->key($combined ? 'theme-appearance' : str_replace('_', '-', $section->key), isInheritable: false)
                ->icon($section->icon)
                ->schema($schema)
                ->columns([
                    'default' => 1,
                    'lg' => 2,
                ]);
        }

        return $form->components([
            Tabs::make('settings')
                ->tabs($tabs)
                ->persistTabInQueryString('tab')
                ->columnSpanFull(),
        ])
            ->statePath('data');
    }

    public function saveSection(string $key): void
    {
        abort_unless(static::canAccess(), 403);
        $section = $this->sections()[$key] ?? null;
        abort_unless($section, 403);
        abort_unless($this->canEditSection($section), 403);
        $context = app(SettingsContextResolver::class)->resolve(SettingsScope::Both);
        $members = [$section];

        if ($key === 'theme' && isset($this->sections()['look_and_feel'])) {
            $appearance = $this->sections()['look_and_feel'];
            abort_unless($this->canEditSection($appearance), 403);
            $members[] = $appearance;
        }
        app('db')->connection($context->connection)->transaction(function () use ($members): void {
            foreach ($members as $member) {
                $this->persistSection($member);
            }
        });
        Notification::make()
            ->title(__('filament-infrastructure::notifications.settings_saved.title', ['section' => $section->label]))
            ->success()
            ->send();

        if (in_array($key, ['theme', 'look_and_feel'], true)) {
            $this->redirect($this->themeReloadUrl() . '?tab=theme-appearance', navigate: false);
        }
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);
        $context = app(SettingsContextResolver::class)->resolve(SettingsScope::Both);
        app('db')->connection($context->connection)
            ->transaction(function (): void {
                foreach ($this->sections() as $section) {
                    if (! $this->canEditSection($section)) {
                        continue;
                    }
                    $this->persistSection($section);
                }
            });
        Notification::make()
            ->title(__('filament-infrastructure::notifications.settings_saved.description'))
            ->success()
            ->send();
    }

    protected function themeReloadUrl(): string
    {
        return static::getUrl();
    }

    protected function sections(): array
    {
        return $this->visibleSections ??= app(SettingsRegistry::class)->sections();
    }

    protected function canEditSection(SettingsSection $section): bool
    {
        return $this->editableSections[$section->key] ??= app(SettingsRegistry::class)->canEdit($section);
    }

    private function persistSection(SettingsSection $section): void
    {
        abort_unless($this->canEditSection($section), 403);
        $fields = $section->fields ? ($section->fields)() : app(SettingsFieldFactory::class)->fields($section->settingsClass);
        $form = Schema::make($this)
            ->components($fields)
            ->statePath('data.' . $section->key)
            ->model($this->form->getRecord() ?? $this->form->getModel());
        // Validate/dehydrate this tab only. Saving relationships inside getState()
        // would write uploaded media before the settings themselves pass validation.
        $values = app(SettingsFieldFactory::class)->normalizeState($section->settingsClass, $form->getState(shouldCallHooksBefore: false), 'data.' . $section->key);
        $settings = app($section->settingsClass)->fill($values);

        try {
            $settings->save();
        } catch (ValidationException $exception) {
            // Domain-level rules may reject values after Filament's form rules
            // pass. Map their keys back to the visible tab instead of losing
            // errors against unprefixed fields such as `api_endpoint`.
            $messages = [];

            foreach ($exception->errors() as $key => $errors) {
                $path = str_starts_with((string) $key, 'data.')
                    ? $key
                    : 'data.' . $section->key . '.' . $key;
                $messages[$path] = $errors;
            }

            throw ValidationException::withMessages($messages);
        }
        $form->saveRelationships();

        // Reflect only persisted values back into the form. Secret fields remain
        // blank on the client and are retained in encrypted settings storage.
        $this->data[$section->key] = array_replace($this->data[$section->key] ?? [], $settings->toArray());
    }
}
