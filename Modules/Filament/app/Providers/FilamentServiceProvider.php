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
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Blade;
use Livewire\Livewire;
use Modules\Base\Diagnostics\Diagnostics;
use Modules\Base\Models\City;
use Modules\Base\Models\Country;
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
use Modules\Filament\Help\PageHelpRegistry;
use Modules\Filament\Livewire\KeyValueModal;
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
        FilamentView::registerRenderHook(PanelsRenderHook::HEAD_END, function (): string {
            $theme = app(ThemeService::class)->resolve('professional_blue');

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
                $theme = app(ThemeService::class)->resolve('professional_blue');
                $panel->viteTheme($defaults->assets())
                    ->darkMode(true)
                    ->colors([...$defaults->colors(), 'primary' => Color::hex($theme['primary'])])
                    ->defaultThemeMode(ThemeMode::from($theme['mode']))
                    ->brandName(config('app.name'));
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
}
