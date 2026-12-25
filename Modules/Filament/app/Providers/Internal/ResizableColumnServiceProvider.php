<?php

declare(strict_types=1);

namespace Modules\Filament\Providers\Internal;

use Asmit\ResizedColumn\Assets\ContentHashCss;
use Asmit\ResizedColumn\ResizedColumnServiceProvider;
use Asmit\ResizedColumn\ResizedColumnTableRegistry;
use Filament\Support\Facades\FilamentAsset;
use Filament\Support\Facades\FilamentView;
use Filament\Tables\View\TablesRenderHook;
use Illuminate\Support\HtmlString;
use Livewire\Livewire;
use Spatie\LaravelPackageTools\Package;

class ResizableColumnServiceProvider extends ResizedColumnServiceProvider
{
    public function configurePackage(Package $package): void
    {
        parent::configurePackage($package);
        $package->setBasePath(base_path('vendor/asmit/resized-column/src'));
    }

    public function packageBooted(): void
    {
        FilamentAsset::register([ContentHashCss::make('resized-column', base_path('vendor/asmit/resized-column/resources/dist/css/resized-column.css'))], 'asmit/resized-column');
        $this->registerTableMacros();
        $this->registerColumnMacros();
        $this->registerStickyPanelHook();
    }

    protected function registerStickyPanelHook(): void
    {
        FilamentView::registerRenderHook(TablesRenderHook::TOOLBAR_END, function (array $scopes): string {
            if (! ResizedColumnTableRegistry::isStickable(get_class(Livewire::current()))) {
                return '';
            }

            return view('asmit-resized-column::sticky-panel', ['triggerAction' => new HtmlString('<button type="button" class="fi-btn fi-btn-size-sm rounded-lg px-3 py-2 text-sm font-semibold ring-1 ring-gray-300 dark:ring-gray-700" x-on:click="toggle()">Pin columns</button>')])->render();
        });
    }
}
