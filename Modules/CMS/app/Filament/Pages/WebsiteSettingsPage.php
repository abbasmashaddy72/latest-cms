<?php

declare(strict_types=1);

namespace Modules\CMS\Filament\Pages;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Illuminate\Contracts\View\View;
use Modules\CMS\Filament\Components\Forms\WebsiteSettingsForm;
use Modules\CMS\Models\Page;
use Modules\CMS\Services\DraftMedia;
use Modules\CMS\Services\PublicWebsitePayload;
use Modules\CMS\Services\WebsiteSeo;
use Modules\CMS\Settings\WebsiteSettings;
use Modules\Filament\Concerns\AuthorizesPage;
use Modules\Filament\Concerns\HasNavigationTitle;
use Modules\Filament\Pages\SettingsPage;
use Modules\Filament\Support\PanelIds;

class WebsiteSettingsPage extends SettingsPage
{
    use AuthorizesPage;
    use HasNavigationTitle;

    protected static ?int $navigationSort = 10;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-globe-alt';

    protected static ?string $slug = 'website-settings';

    public static function getNavigationGroup(): ?string
    {
        return __('cms::navigations.groups.general_settings');
    }

    public static function getNavigationLabel(): string
    {
        return __('cms::navigations.labels.website');
    }

    public static function canAccessDomain(array $parameters = []): bool
    {
        return Filament::getCurrentOrDefaultPanel()?->getId() === PanelIds::CMS
            && Filament::auth()->user()?->can('manage_website_settings') === true;
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->form->fill(app(WebsiteSettings::class)->toArray());
    }

    public function form(Schema $schema): Schema
    {
        $tabs = [];
        $icons = [
            'website' => 'globe-alt',
            'contact' => 'map-pin',
            'theme' => 'swatch',
            'typography' => 'language',
            'header' => 'bars-3',
            'footer' => 'bars-3-bottom-left',
            'navigation' => 'queue-list',
            'seo' => 'magnifying-glass',
            'advanced' => 'cog-6-tooth',
        ];

        foreach (WebsiteSettingsForm::groups() as $group => $keys) {
            $tabs[] = Tab::make(__('cms::labels.website.' . $group))
                ->icon('heroicon-o-' . $icons[$group])
                ->schema([
                    ...($group === 'theme' ? WebsiteSettingsForm::themeSchema() : WebsiteSettingsForm::fields($group)),
                    Actions::make([
                        Action::make('save_' . $group)
                            ->label(__('cms::actions.website.save_tab'))
                            ->action(fn () => $this->saveSection($group)),
                    ])->columnSpanFull(),
                ])
                ->columns($group === 'theme' ? 1 : 2);
        }

        return $schema->components([
            Tabs::make('website_settings')
                ->tabs($tabs)
                ->persistTabInQueryString(),
        ])
            ->statePath('data');
    }

    public function saveSection(string $key): void
    {
        abort_unless(static::canAccess(), 403);
        $groups = WebsiteSettingsForm::groups();
        abort_unless(isset($groups[$key]), 422);
        $values = array_intersect_key((array) $this->form->getState(), array_flip($groups[$key]));
        $values = app(DraftMedia::class)->stage($values);

        foreach (['logo_url', 'favicon_url', 'background_image'] as $image) {
            if (array_key_exists($image, $values)) {
                $values[$image] = app(DraftMedia::class)->path($values[$image]) ?? '';
            }
        }
        app(WebsiteSettings::class)->fill($values)->save();

        foreach ($values as $field => $value) {
            $this->data[$field] = in_array($field, ['logo_url', 'favicon_url', 'background_image'], true) ? ($value === '' ? [] : [$value]) : $value;
        }
        Notification::make()
            ->title(__('cms::notifications.website_settings_saved_label'))
            ->success()
            ->send();
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);
        $values = app(DraftMedia::class)->stage((array) $this->form->getState());

        foreach (['logo_url', 'favicon_url', 'background_image'] as $image) {
            if (array_key_exists($image, $values)) {
                $values[$image] = app(DraftMedia::class)->path($values[$image]) ?? '';
            }
        }
        app(WebsiteSettings::class)->fill($values)->save();
        $this->data = $values;
    }

    public function getFooter(): ?View
    {
        return view('cms::filament.preview');
    }

    public function renderUnsavedPreview(): string
    {
        abort_unless(static::canAccess(), 403);
        $settings = clone app(WebsiteSettings::class);
        $values = app(DraftMedia::class)->stage((array) $this->form->getRawState());

        foreach (['logo_url', 'favicon_url', 'background_image'] as $image) {
            $values[$image] = app(DraftMedia::class)->path($values[$image] ?? null) ?? '';
        }
        $settings->fill($values);
        $page = Page::published()->where('is_front_page', true)->first() ?? new Page(['title' => $settings->title]);
        $payload = app(PublicWebsitePayload::class)->make($page, 'page', settings: $settings, preview: true);

        return view('cms::app', ['payload' => $payload, 'seo' => app(WebsiteSeo::class)->prepare($page->seoMeta, $page)])->render();
    }
}
