<?php

declare(strict_types=1);

namespace Modules\Filament\Providers;

use Filament\Enums\ThemeMode;
use Filament\Facades\Filament;
use Filament\Support\Assets\Css;
use Filament\Support\Assets\Js;
use Filament\Support\Colors\Color;
use Filament\Support\Facades\FilamentAsset;
use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\ViewField;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Blade;
use Illuminate\Validation\Rule;
use Livewire\Livewire;
use Modules\Base\Diagnostics\Diagnostics;
use Modules\Base\Models\City;
use Modules\Base\Models\Country;
use Modules\Base\Models\SettingAsset;
use Modules\Base\Models\State;
use Modules\Base\Modules\ModuleServiceProvider;
use Modules\Base\Providers\Concerns\RegistersModelPolicies;
use Modules\Filament\Actions\Imports\ImportAuthorization;
use Modules\Filament\Console\Developer\GenerateModulePolicies;
use Modules\Filament\Console\Developer\UpdateBladeComponents;
use Modules\Filament\Console\HelpInventory;
use Modules\Filament\Console\MakeExporterCommand;
use Modules\Filament\Console\MakeImporterCommand;
use Modules\Filament\Console\PruneReports;
use Modules\Filament\Diagnostics\LivewireDiagnostics;
use Modules\Filament\Exports\ExportAuthorization;
use Modules\Filament\Forms\Components\ThemePicker;
use Modules\Filament\Forms\UploadHelp;
use Modules\Filament\Help\PageHelpRegistry;
use Modules\Filament\Livewire\KeyValueModal;
use Modules\Filament\Settings\BrandingSettings;
use Modules\Filament\Settings\GeneralSettings;
use Modules\Filament\Settings\LocalizationSettings;
use Modules\Filament\Settings\LookAndFeelSettings;
use Modules\Filament\Settings\SettingsSection;
use Modules\Filament\Settings\ThemeSettings;
use Modules\Filament\Models\SavedTableFilter;
use Modules\Filament\Policies\ActivityPolicy;
use Modules\Filament\Policies\AuthenticationLogPolicy;
use Modules\Filament\Policies\CityPolicy;
use Modules\Filament\Policies\CountryPolicy;
use Modules\Filament\Policies\StatePolicy;
use Modules\Filament\Providers\Internal\FilamentDefaultsServiceProvider;
use Modules\Filament\Providers\Internal\FilamentMacroServiceProvider;
use Modules\Filament\Providers\Internal\ResizableColumnServiceProvider;
use Modules\Filament\Settings\SettingsFieldFactory;
use Modules\Filament\Settings\SettingsRegistry;
use Modules\Filament\Panel\PanelDefaults;
use Modules\Filament\Themes\ThemeRegistry;
use Modules\Filament\Themes\ThemeService;
use Modules\Filament\View\Components\LocationMap;
use Rappasoft\LaravelAuthenticationLog\Models\AuthenticationLog;
use Spatie\Activitylog\Models\Activity;
use Throwable;

class FilamentServiceProvider extends ModuleServiceProvider
{
    use RegistersModelPolicies;

    protected string $moduleKey = 'filament';

    protected bool $moduleDefaultConfig = false;

    protected bool $moduleDefaultViews = false;

    protected bool $moduleDefaultTranslations = false;

    protected function registerModule(): void
    {
        $this->mergeConfigFrom(module_path('Filament', 'config/config.php'), 'filament-infrastructure');
        $this->loadTranslationsFrom(module_path('Filament', 'lang'), 'filament-infrastructure');
        $this->app->singleton(ImportAuthorization::class);
        $this->app->singleton(ExportAuthorization::class);
        $this->app->singleton(SettingsRegistry::class);
        $this->app->singleton(SettingsFieldFactory::class);
        $this->app->singleton(ThemeRegistry::class);
        $this->app->singleton(PageHelpRegistry::class);
        $this->app->scoped(LivewireDiagnostics::class);
        $this->app->register(ResizableColumnServiceProvider::class);
        $this->app->register(FilamentMacroServiceProvider::class);
        $this->app->register(FilamentDefaultsServiceProvider::class);
    }

    protected function bootModule(): void
    {
        $this->loadTranslationsFrom(module_path('Filament', 'lang/tiptap-editor'), 'filament-tiptap-editor');
        $this->loadViewsFrom(module_path('Filament', 'resources/views/rich-editor'), 'filament-tiptap-editor');
        LivewireDiagnostics::register();
        FilamentView::registerRenderHook(PanelsRenderHook::BODY_END, function (): string {
            $panel = Filament::getCurrentOrDefaultPanel();
            $guard = $panel?->getAuthGuard() ?? config('auth.defaults.guard', 'web');
            $actorId = auth($guard)->id();
            $context = 'central';

            return view('filament-infrastructure::components.request-feedback', ['panelZoomStorageKey' => hash('sha256', $context . ':' . $guard . ':' . $actorId)])->render();
        });
        FilamentView::registerRenderHook(PanelsRenderHook::HEAD_START, fn (): string => view('filament-infrastructure::components.diagnostics', ['module' => 'filament'])->render());
        $this->registerPlatformSettingsSections();
        FilamentView::registerRenderHook(PanelsRenderHook::HEAD_END, function (): string {
            $themeKey = 'professional_blue';
            try {
                $themeKey = app(ThemeSettings::class)->theme_key ?: 'professional_blue';
            } catch (\Throwable) {
            }
            $theme = app(ThemeService::class)->resolve($themeKey);

            return view('filament-infrastructure::filament.theme-palette', [
                'palette' => Color::hex($theme['primary']),
            ])->render();
        });
        FilamentView::registerRenderHook(PanelsRenderHook::PAGE_HEADER_ACTIONS_BEFORE, fn (): string => view('filament-infrastructure::filament.global-back')->render());
        FilamentView::registerRenderHook(PanelsRenderHook::SIDEBAR_FOOTER, fn (): string => view('filament-infrastructure::filament.footer.powered-by')->render());
        Filament::serving(function (): void {
            $panel = Filament::getCurrentOrDefaultPanel();

            if ($panel) {
                $defaults = app(PanelDefaults::class);
                $themeKey = 'professional_blue';
                $brandName = config('app.name');
                try {
                    $themeKey = app(ThemeSettings::class)->theme_key ?: 'professional_blue';
                    $brandName = app(\Modules\CMS\Settings\WebsiteSettings::class)->title ?: $brandName;
                    $brandingSettings = app(BrandingSettings::class);
                    app(\Modules\Filament\Panel\PanelMedia::class)->configure(
                        $panel,
                        SettingAsset::branding(true),
                        $brandingSettings->logo_height,
                        $brandingSettings->logo_width,
                        $brandingSettings->logo_sizing,
                    );
                } catch (\Throwable) {
                }
                $theme = app(ThemeService::class)->resolve($themeKey);
                $panel->viteTheme($defaults->assets())
                    ->darkMode(true)
                    ->colors([...$defaults->colors(), 'primary' => Color::hex($theme['primary'])])
                    ->defaultThemeMode(ThemeMode::from($theme['mode']))
                    ->brandName($brandName);
            }

            request()->attributes->set('diagnostics_panel', $panel?->getId());
            Diagnostics::record('filament', 'panels', 'filament.serving', fn (): array => ['panel' => Filament::getCurrentOrDefaultPanel()?->getId()]);
        });
        Livewire::component('filament-infrastructure.key-value-modal', KeyValueModal::class);
        $this->commands([
            HelpInventory::class,
            PruneReports::class,
            GenerateModulePolicies::class,
            UpdateBladeComponents::class,
        ]);
        $this->registerModelPolicies();
        FilamentView::registerRenderHook(PanelsRenderHook::PAGE_HEADER_ACTIONS_AFTER, function (array $scopes): string {
            try {
                $help = app(PageHelpRegistry::class)->forScopes($scopes);
            } catch (Throwable $exception) {
                report($exception);

                return '';
            }
            Diagnostics::record('filament', 'documentation', 'help.resolved', fn (): array => ['count' => count($scopes), 'result' => $help ? 'resolved' : 'unavailable']);

            return $help ? view('filament-infrastructure::help.page-help', compact('help'))->render() : '';
        });
        Relation::morphMap(['App\Models\SavedTableFilter' => SavedTableFilter::class], false);
        Blade::component(LocationMap::class, 'filament-infrastructure-location-map');
        Blade::anonymousComponentPath(module_path('Filament', 'resources/views/components'));
        $this->loadViewsFrom(module_path('Filament', 'resources/views'), 'filament-infrastructure');
        $this->app->make('view')->prependNamespace('filament-widgets', module_path('Filament', 'resources/views/widgets'));
        $this->loadViewsFrom(module_path('Filament', 'resources/views/cookie-consent'), 'cookie-consent');
        $this->loadTranslationsFrom(module_path('Filament', 'lang'), 'cookie-consent');
        $this->app->resolving(EncryptCookies::class, function (EncryptCookies $middleware): void {
            $middleware->disableFor((string) config('cookie-consent.cookie_name'));
        });
        $this->commands([
            MakeImporterCommand::class,
            MakeExporterCommand::class,
        ]);

        $this->publishes([
            module_path('Filament', 'resources/assets/leaflet') => public_path('vendor/leaflet'),
            base_path('vendor/ysfkaya/filament-phone-input/images/vendor/intl-tel-input/build') => public_path('images/vendor/intl-tel-input/build'),
        ], 'filament-infrastructure-assets');
        FilamentAsset::register([
            Css::make('leaflet', module_path('Filament', 'resources/assets/leaflet/leaflet.css'))->relativePublicPath('vendor/leaflet/leaflet.css'),
            Js::make('leaflet', module_path('Filament', 'resources/assets/leaflet/leaflet.js')),
        ], package: 'filament-infrastructure');
    }

    protected function modelPolicies(): array
    {
        return [
            City::class => CityPolicy::class,
            Country::class => CountryPolicy::class,
            State::class => StatePolicy::class,
            AuthenticationLog::class => AuthenticationLogPolicy::class,
            Activity::class => ActivityPolicy::class,
        ];
    }

    protected function registerPlatformSettingsSections(): void
    {
        $registry = app(SettingsRegistry::class);
        $factory = app(SettingsFieldFactory::class);

        foreach ([
            'Branding' => ['label' => 'Branding', 'icon' => 'heroicon-o-building-office-2', 'class' => BrandingSettings::class],
            'Theme' => ['label' => 'Color Palette', 'icon' => 'heroicon-o-paint-brush', 'class' => ThemeSettings::class],
            'Localization' => ['label' => 'Localization', 'icon' => 'heroicon-o-language', 'class' => LocalizationSettings::class],
        ] as $name => $meta) {
            $class = $meta['class'];
            $registry->register(new SettingsSection(
                strtolower($name),
                $meta['label'],
                $class,
                $meta['icon'],
                fn (): array => $this->platformSettingFields($name, $class),
                module: 'filament',
            ));
        }

        $registry->register(new SettingsSection(
            'look_and_feel',
            __('filament-infrastructure::labels.look_appearance_label'),
            LookAndFeelSettings::class,
            'heroicon-o-squares-2x2',
            fields: fn (): array => [
                Section::make(__('filament-infrastructure::labels.look_appearance_label'))
                    ->description('Choose the visual style for the admin panel.')
                    ->icon('heroicon-o-squares-2x2')
                    ->schema($factory->fields(LookAndFeelSettings::class))
                    ->columnSpanFull(),
            ],
            module: 'filament',
        ));

        $factory->override(
            LookAndFeelSettings::class,
            'appearance',
            fn (string $key): ViewField => ViewField::make($key)
                ->view('filament-infrastructure::forms.components.appearance-picker')
                ->hiddenLabel()
                ->rules([Rule::in(array_keys(app(ThemeRegistry::class)->appearances()))])
                ->afterStateHydrated(fn (ViewField $component, ?string $state): ViewField => $component->state(app(ThemeRegistry::class)->resolveAppearance($state)))
                ->columnSpanFull()
        );

        $factory->override(
            LocalizationSettings::class,
            'locales',
            fn (string $key): Select => Select::make($key)
                ->label('Available locales')
                ->options(LocalizationSettings::supportedLocaleOptions())
                ->multiple()
                ->preload()
                ->required()
        );

        $factory->override(
            ThemeSettings::class,
            'theme_key',
            fn (string $key): ThemePicker => ThemePicker::make($key)
                ->hiddenLabel()
                ->afterStateHydrated(fn (ThemePicker $component, ?string $state): ThemePicker => $component->state(isset(app(ThemeRegistry::class)->all()[$state ?? '']) ? $state : 'professional_blue'))
                ->columnSpanFull()
        );
    }

    private function platformSettingFields(string $name, string $class): array
    {
        $fields = collect(app(SettingsFieldFactory::class)->fields($class))->keyBy(fn ($field) => $field->getName());

        if ($name === 'Theme') {
            return [
                Section::make('Color Palette')
                    ->description('Choose the primary accent palette for the admin panel.')
                    ->icon('heroicon-o-swatch')
                    ->schema($fields->values()->all())
                    ->columnSpanFull(),
            ];
        }

        if ($name === 'Branding') {
            return [
                Section::make('Visual Identity')
                    ->description('Upload light/dark logos and favicon for the admin panel and website fallback.')
                    ->schema([
                        SpatieMediaLibraryFileUpload::make('light_logo')
                            ->helperText(fn ($component): string => UploadHelp::for($component))
                            ->label('Logo (Light mode)')
                            ->collection('light_logo')
                            ->image()
                            ->maxSize(4096),
                        SpatieMediaLibraryFileUpload::make('dark_logo')
                            ->helperText(fn ($component): string => UploadHelp::for($component))
                            ->label('Logo (Dark mode)')
                            ->collection('dark_logo')
                            ->image()
                            ->maxSize(4096),
                        SpatieMediaLibraryFileUpload::make('favicon')
                            ->helperText(fn ($component): string => UploadHelp::for($component))
                            ->label('Favicon')
                            ->collection('favicon')
                            ->acceptedFileTypes(['image/png', 'image/x-icon', 'image/vnd.microsoft.icon'])
                            ->maxSize(1024),
                        $fields['logo_sizing']->live()->columnSpanFull(),
                        $fields['logo_height']->hidden(fn (Get $get): bool => $get('logo_sizing') === 'width'),
                        $fields['logo_width']->hidden(fn (Get $get): bool => $get('logo_sizing') === 'height'),
                    ])
                    ->columns(['default' => 1, 'md' => 2]),
            ];
        }

        return $fields->values()->all();
    }
}
