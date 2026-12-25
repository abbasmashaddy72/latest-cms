<?php

declare(strict_types=1);

namespace Modules\Filament\Pages;

use Filament\Facades\Filament;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\ViewField;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rule;
use Modules\Filament\Concerns\HasNavigationTitle;
use Modules\Filament\Forms\Components\ThemePicker;
use Modules\Filament\Themes\ThemeRegistry;
use Modules\Filament\Themes\ThemeService;

class Theme extends Page
{
    use HasNavigationTitle;

    public ?array $data = [];

    protected static bool $shouldRegisterNavigation = false;

    protected string $view = 'filament-infrastructure::pages.theme';

    public static function getNavigationLabel(): string
    {
        return __('filament-infrastructure::navigations.theme');
    }

    public static function canAccess(): bool
    {
        return Filament::auth()->check();
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);

        $selection = app(ThemeService::class)->get();
        $appearance = filled($selection['appearance'] ?? null)
            ? app(ThemeRegistry::class)->resolveAppearance($selection['appearance'])
            : '';

        $this->form->fill([
            ...$selection,
            'theme_key' => $selection['theme_key'] ?? '',
            'appearance' => $appearance,
            'mode' => $selection['mode'] ?? null,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('Color Palette'))
                ->description(__('Choose a palette or use the platform default. Personal settings affect only your account.'))
                ->icon('heroicon-o-swatch')
                ->schema([
                    ThemePicker::make('theme_key')
                        ->label(__('Color Palette'))
                        ->hiddenLabel()
                        ->columnSpanFull(),
                    ColorPicker::make('primary')
                        ->label(__('Custom primary color'))
                        ->placeholder('#2563eb')
                        ->helperText(__('Use a six-digit hex color, or leave empty for the palette color.'))
                        ->rules(['nullable', 'regex:/^#[0-9a-f]{6}$/iD']),
                ])
                ->columns(['default' => 1, 'md' => 2]),
            Section::make(__('filament-infrastructure::labels.look_appearance_label'))
                ->description(__('Choose an appearance and color mode. Your explicit browser mode remains in control until you change it.'))
                ->icon('heroicon-o-squares-2x2')
                ->schema([
                    ViewField::make('appearance')
                        ->label(__('filament-infrastructure::labels.look_appearance_label'))
                        ->hiddenLabel()
                        ->view('filament-infrastructure::forms.components.appearance-picker')
                        ->rules([
                            'nullable',
                            Rule::in(array_keys(app(ThemeRegistry::class)->appearances())),
                        ])->columnSpanFull(),
                    Select::make('mode')
                        ->label(__('Default color mode'))
                        ->placeholder(__('Follow palette or platform default'))
                        ->options([
                            'system' => __('System'),
                            'light' => __('Light'),
                            'dark' => __('Dark'),
                        ])
                        ->helperText(__('A new selection also updates this browser. The Filament theme switcher can override it later.')),
                ])
                ->columns(['default' => 1, 'md' => 2]),
        ])
            ->statePath('data');
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);

        $service = app(ThemeService::class);
        $previousMode = $service->get()['mode'] ?? null;
        $selection = $this->form->getState();
        $service->save($selection);

        // A changed mode is an explicit choice. An unchanged mode must not
        // replace a later choice made through Filament's browser switcher.
        $modeChanged = ($selection['mode'] ?? null) !== $previousMode;

        $this->dispatch('insure360-theme-saved', mode: $selection['mode'] ?? null, modeChanged: $modeChanged, resetBrowserMode: false);
    }

    public function resetTheme(): void
    {
        abort_unless(static::canAccess(), 403);

        app(ThemeService::class)->save([]);
        $this->form->fill([
            'theme_key' => '',
            'appearance' => '',
            'primary' => null,
            'mode' => null,
        ]);

        $this->dispatch('insure360-theme-saved', mode: null, modeChanged: true, resetBrowserMode: true);
    }
}
