<?php

declare(strict_types=1);

namespace Modules\Filament\Providers\Internal;

use Closure;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Support\Facades\FilamentView;
use Filament\Tables\Columns\Column;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Tables\View\TablesRenderHook;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Modules\Base\Support\MoneyHelpers;
use Modules\Filament\Models\SavedTableFilter;
use Modules\Filament\Tables\PreferenceIdentity;
use WeakMap;

class FilamentMacroServiceProvider extends ServiceProvider
{
    /** @var WeakMap<object, array<class-string, bool>>|null */
    private static ?WeakMap $savedFilterHooks = null;

    /**
     * Prevent repeated table hydration from registering duplicate render hooks.
     *
     * @param class-string $class
     */
    public static function claimSavedFilterHook(string $class): bool
    {
        $manager = FilamentView::getFacadeRoot();
        $hooks = self::$savedFilterHooks ??= new WeakMap;
        $registered = $hooks[$manager] ?? [];
        if (isset($registered[$class])) {
            return false;
        }
        $hooks[$manager] = [...$registered, $class => true];

        return true;
    }

    public static function configureCreateAuthorization(Select $select, ?string $permission): Select
    {
        return $select->createOptionAction(function (Action $action, $component) use ($permission) {
            $relatedModel = $component
                ->getRelationship()
                ->getRelated()::class;
            $permissionName = $permission ?? 'create';
            $allowed = fn (): bool => (bool) Filament::auth()
                ->user() && Gate::forUser(Filament::auth()->user())->allows($permissionName, $relatedModel);

            return $action->hidden(fn (): bool => ! $allowed())
                ->authorize($allowed);
        });
    }

    public static function configureUpdateAuthorization(Select $select, ?string $permission): Select
    {
        return $select->editOptionAction(function (Action $action, Select $component) use ($permission) {
            $permissionName = $permission ?? 'update';
            $allowed = static function () use ($component, $permissionName): bool {
                $relatedModel = $component->getSelectedRecord();
                $user = Filament::auth()->user();

                return $relatedModel !== null && $user !== null && Gate::forUser($user)->allows($permissionName, $relatedModel);
            };

            return $action->hidden(fn (): bool => ! $allowed())
                ->authorize($allowed);
        });
    }

    public function boot(): void
    {
        $this->registerCombinedAuthorizationMacro();
        $this->registerCreateAuthorizationMacro();
        $this->registerCustomHeading();
        $this->registerSavedFilterMacro();
        $this->registerSelectAllMacro();
        $this->registerTextColumnMacro();
        $this->registerUpdateAuthorizationMacro();
    }

    /**
     * Register the macro for combined create and update authorization with dynamic permissions.
     */
    protected function registerCombinedAuthorizationMacro(): void
    {
        self::registerMacro(Select::class, 'withAuthorization', function (?string $createPermission = null, ?string $updatePermission = null) {
            $select = $this;

            return FilamentMacroServiceProvider::configureUpdateAuthorization(FilamentMacroServiceProvider::configureCreateAuthorization($select, $createPermission), $updatePermission);
        });
    }

    /**
     * Register the macro for handling create authorization with dynamic permission.
     */
    protected function registerCreateAuthorizationMacro(): void
    {
        self::registerMacro(Select::class, 'withCreateAuthorization', function (?string $permission = null) {
            $select = $this;

            return FilamentMacroServiceProvider::configureCreateAuthorization($select, $permission);
        });
    }

    protected function registerCustomHeading(): void
    {
        self::registerMacro(Table::class, 'withCustomHeading', function () {
            $livewire = $this->getLivewire();

            if (method_exists($livewire, 'getTableHeading')) {
                $tableId = $livewire::class;
                FilamentView::registerRenderHook(TablesRenderHook::TOOLBAR_START, fn () => view('filament-infrastructure::tables.heading', [
                    'title' => $livewire->getTableHeading(),
                    'id' => $tableId,
                ]), $tableId);
            }

            return $this->heading(null);
        });
    }

    protected function registerSavedFilterMacro(): void
    {
        self::registerMacro(
            Table::class,
            'withSavedFilterButtons',
            function (array $presets = []) {
                $livewireClass = get_class($this->getLivewire());
                if (! FilamentMacroServiceProvider::claimSavedFilterHook($livewireClass)) {
                    return $this;
                }
                FilamentView::registerRenderHook(
                    TablesRenderHook::TOOLBAR_BEFORE,
                    static fn () => view('filament-infrastructure::components.filament.saved-filter-buttons', [
                        'tableName' => $livewireClass,
                        'presets' => $presets,
                        'filters' => SavedTableFilter::query()
                            ->where(fn ($query) => $query->where('user_id', Filament::auth()->id())->orWhere('is_shared', true))
                            ->where('panel', PreferenceIdentity::panel())
                            ->where('table_name', $livewireClass)
                            ->orderBy('name')
                            ->get(),
                    ]),
                    scopes: $livewireClass
                );

                return $this;
            }
        );
    }

    /**
     * Register a Select macro to add a "Select All" action and handle relationships dynamically.
     */
    protected function registerSelectAllMacro(): void
    {
        self::registerMacro(
            Select::class,
            'withSelectAllAction',
            function () {
                $select = $this;

                return $select
                    ->hintAction(function (Select $component, $state) {
                        return Action::make(__('filament-infrastructure::labels.select_all'))->action(fn () => $component->state(array_keys($component->getEnabledOptions())));
                    });
            }
        );
    }

    /**
     * Register the text column macro for formatting numbers in Indian number format.
     */
    protected function registerTextColumnMacro(): void
    {
        self::registerMacro(TextColumn::class, 'formatIndianNumber', function () {
            $column = $this;

            return $column->formatStateUsing(function ($state) {
                if (is_numeric($state)) {
                    return MoneyHelpers::numberToIndianFormat($state);
                }

                return $state;
            });
        });
    }

    /**
     * Register the macro for handling update authorization with dynamic permission.
     */
    protected function registerUpdateAuthorizationMacro(): void
    {
        self::registerMacro(Select::class, 'withUpdateAuthorization', function (?string $permission = null) {
            $select = $this;

            return FilamentMacroServiceProvider::configureUpdateAuthorization($select, $permission);
        });
    }

    /**
     * @template T of \Filament\Support\Components\Component
     *
     * @param class-string<T> $class
     *
     * @param-closure-this T $macro
     */
    private static function registerMacro(string $class, string $name, Closure $macro): void
    {
        $class::macro($name, $macro);
    }
}
