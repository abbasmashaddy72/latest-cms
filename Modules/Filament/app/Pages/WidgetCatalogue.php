<?php

declare(strict_types=1);

namespace Modules\Filament\Pages;

use BackedEnum;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Dashboard;
use Filament\Pages\Page;
use Livewire\Attributes\Locked;
use Modules\Base\Contracts\ActorAuthorizer;
use Modules\Base\Contracts\ContextProvider;
use Modules\Base\Contracts\ModuleAccess;
use Modules\Filament\Concerns\HasNavigationTitle;
use Modules\Filament\Widgets\DashboardComposition;
use Modules\Filament\Widgets\WidgetCatalogue as Catalogue;

class WidgetCatalogue extends Page
{
    use HasNavigationTitle;

    #[Locked]
    public string $dashboard = '';

    public array $selected = [];

    public string $scope = 'personal';

    #[Locked]
    public ?string $preview = null;

    protected static bool $shouldRegisterNavigation = false;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-squares-2x2';

    protected string $view = 'filament-infrastructure::pages.widget-catalogue';

    /** @var array<class-string, array<string, array{label:string, defaults:array, available:array, parameters?:array}>> */
    private array $definitionsByPage = [];

    /** @var class-string<Dashboard>|null */
    private ?string $resolvedDashboardPage = null;

    public static function getNavigationLabel(): string
    {
        return __('filament-infrastructure::navigations.manage_widgets');
    }

    public static function canAccess(): bool
    {
        $context = app(ContextProvider::class)->current();

        return app(ModuleAccess::class)
            ->decide('filament', $context)
            ->allowed()
            && app(ActorAuthorizer::class)
                ->allows('page_WidgetCatalogue', $context);
    }

    public function getHeading(): string
    {
        return $this->dashboardDefinition()['label'] . ' — ' . __('filament-infrastructure::actions.manage_widgets');
    }

    /** Return to the exact dashboard that opened this catalogue, on the active panel. */
    public function dashboardReturnUrl(): string
    {
        $page = $this->dashboardPage();

        return $page::getUrl($this->dashboardDefinition()['parameters'] ?? []);
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);

        $this->dashboard = (string) (request()->query('dashboard') ?: $this->defaultDashboard());
        $page = $this->dashboardPage();
        abort_unless($page::canAccess(), 403);

        $this->selected = app(DashboardComposition::class)->selectedForDashboard(
            $this->panelId(),
            $this->dashboard,
            $this->dashboardDefinition()['defaults'],
            $this->dashboardDefinition()['available'],
        );
    }

    public function hydrate(): void
    {
        abort_unless(static::canAccess() && $this->dashboardPage()::canAccess(), 403);
    }

    public function updatedSelected(): void
    {
        abort_unless($this->canEditScope(), 403);

        $eligible = $this->catalogue();

        $this->selected = array_values(array_unique(array_filter(
            $this->selected,
            static fn (mixed $id): bool => is_string($id)
                && isset($eligible[$id]),
        )));

        if ($this->preview !== null && ! isset($eligible[$this->preview])) {
            $this->preview = null;
        }

        $this->preview ??= end($this->selected) ?: null;
    }

    public function previewWidget(string $id): void
    {
        abort_unless(static::canAccess(), 403);
        abort_unless(isset($this->catalogue()[$id]), 403);

        $this->preview = $id;
    }

    public function clearPreview(): void
    {
        abort_unless(static::canAccess(), 403);

        $this->preview = null;
    }

    public function moveWidget(string $id, int $direction): void
    {
        abort_unless($this->canEditScope(), 403);
        abort_unless(in_array($direction, [-1, 1], true), 403);
        abort_unless(isset($this->catalogue()[$id]), 403);

        validator(
            ['selected' => $this->selected],
            [
                'selected' => ['array', 'list', 'max:24'],
                'selected.*' => [
                    'required',
                    'string',
                    'distinct',
                    'max:120',
                ],
            ],
        )->validate();

        $index = array_search($id, $this->selected, true);

        abort_unless($index !== false, 403);

        $target = $index + $direction;

        if (! array_key_exists($target, $this->selected)) {
            return;
        }

        [
            $this->selected[$index],
            $this->selected[$target],
        ] = [
            $this->selected[$target],
            $this->selected[$index],
        ];
    }

    public function changeScope(string $scope): void
    {
        abort_unless(static::canAccess(), 403);
        abort_unless(in_array($scope, ['personal', 'global'], true), 403);

        if ($scope === 'global') {
            abort_unless($this->canManageGlobalLayout(), 403);
        }

        $composition = app(DashboardComposition::class);
        $panel = $this->panelId();

        $this->scope = $scope;

        $this->selected = $scope === 'global'
            ? $composition->selectedGlobalForDashboard($panel, $this->dashboard, $this->dashboardDefinition()['defaults'], $this->dashboardDefinition()['available'])
            : $composition->selectedForDashboard($panel, $this->dashboard, $this->dashboardDefinition()['defaults'], $this->dashboardDefinition()['available']);

        $this->preview = null;
    }

    public function saveLayout(): void
    {
        abort_unless($this->canEditScope(), 403);

        $composition = app(DashboardComposition::class);
        $panel = $this->panelId();
        $allowed = $this->dashboardDefinition()['available'];

        if ($this->scope === 'global') {
            $composition->saveGlobalForDashboard($panel, $this->dashboard, $this->selected, $allowed);
        } else {
            $composition->saveForDashboard($panel, $this->dashboard, $this->selected, $allowed);
        }

        Notification::make()
            ->title(
                $this->scope === 'global'
                    ? __('filament-infrastructure::notifications.widget_layout.global.title')
                    : __('filament-infrastructure::notifications.widget_layout.personal.title')
            )
            ->body(
                $this->scope === 'global'
                    ? __('filament-infrastructure::notifications.widget_layout.global.description')
                    : __('filament-infrastructure::notifications.widget_layout.personal.description')
            )
            ->success()
            ->send();

        $this->dispatch('dashboard-layout-saved');
    }

    public function resetLayout(): void
    {
        abort_unless($this->canEditScope(), 403);

        $composition = app(DashboardComposition::class);
        $panel = $this->panelId();

        if ($this->scope === 'global') {
            $composition->resetGlobalForDashboard($panel, $this->dashboard);

            $this->selected = $composition->selectedGlobalForDashboard($panel, $this->dashboard, $this->dashboardDefinition()['defaults'], $this->dashboardDefinition()['available']);
        } else {
            $composition->resetForDashboard($panel, $this->dashboard);

            $this->selected = $composition->selectedForDashboard($panel, $this->dashboard, $this->dashboardDefinition()['defaults'], $this->dashboardDefinition()['available']);
        }

        $this->preview = null;

        $this->dispatch('dashboard-layout-saved');
    }

    public function canManageLayout(): bool
    {
        if (! static::canAccess()) {
            return false;
        }

        return app(ActorAuthorizer::class)->allows(
            'manage_dashboard_layout',
            app(ContextProvider::class)->current(),
        );
    }

    public function canManageGlobalLayout(): bool
    {
        if (! static::canAccess()) {
            return false;
        }

        $context = app(ContextProvider::class)->current();

        return $context->tenantId === null
            && app(ActorAuthorizer::class)->allows(
                'manage_global_dashboard_layout',
                $context,
            );
    }

    public function canEditScope(): bool
    {
        return match ($this->scope) {
            'personal' => $this->canManageLayout(),
            'global' => $this->canManageGlobalLayout(),
            default => false,
        };
    }

    /** @return array<string, array{label:string, url:string}> */
    public function dashboardChoices(): array
    {
        abort_unless(static::canAccess() && $this->dashboardPage()::canAccess(), 403);
        $choices = [];

        foreach ($this->definitionsFor($this->dashboardPage()) as $id => $definition) {
            $choices[$id] = ['label' => $definition['label'], 'url' => static::getUrl(['dashboard' => $id])];
        }

        return $choices;
    }

    public function catalogue(): array
    {
        abort_unless(static::canAccess() && $this->dashboardPage()::canAccess(), 403);

        return app(DashboardComposition::class)->availableForDashboard(
            $this->panelId(),
            $this->dashboard,
            $this->dashboardDefinition()['available'],
        );
    }

    protected function getViewData(): array
    {
        $catalogue = $this->catalogue();

        $previewEntry = $this->preview !== null
            ? ($catalogue[$this->preview] ?? null)
            : null;

        $previewWidgets = $previewEntry !== null
            ? app(Catalogue::class)->resolve(
                [$this->preview],
                $this->panelId(),
            )
            : [];

        return [
            'catalogue' => $catalogue,
            'previewWidgets' => $previewWidgets,
            'previewLabel' => $previewEntry !== null
                ? $previewEntry['definition']->getLabel()
                : null,
        ];
    }

    private function panelId(): string
    {
        $panel = Filament::getCurrentOrDefaultPanel();

        abort_if($panel === null, 403);

        return $panel->getId();
    }

    /** Resolve only a dashboard registered on the active Filament panel. */
    private function dashboardPage(): string
    {
        if ($this->resolvedDashboardPage !== null) {
            return $this->resolvedDashboardPage;
        }

        foreach (Filament::getCurrentOrDefaultPanel()?->getPages() ?? [] as $page) {
            if (
                is_string($page)
                && is_subclass_of($page, Dashboard::class)
                && method_exists($page, 'widgetCatalogueId')
                && ($page::widgetCatalogueId() === $this->dashboard || method_exists($page, 'widgetCatalogueDefinitions') && isset($this->definitionsFor($page)[$this->dashboard]))
            ) {
                return $this->resolvedDashboardPage = $page;
            }
        }

        abort(404, 'Dashboard widget catalogue not found.');
    }

    /** @return array{label:string, defaults:array, available:array, parameters?:array} */
    private function dashboardDefinition(): array
    {
        return $this->definitionsFor($this->dashboardPage())[$this->dashboard];
    }

    /** @return array<string, array{label:string, defaults:array, available:array, parameters?:array}> */
    private function definitionsFor(string $page): array
    {
        return $this->definitionsByPage[$page] ??= method_exists($page, 'widgetCatalogueDefinitions')
            ? $page::widgetCatalogueDefinitions()
            : [$page::widgetCatalogueId() => [
                'label' => $page::widgetCatalogueLabel(),
                'defaults' => $page::widgetCatalogueDefaults(),
                'available' => $page::widgetCatalogueAvailable(),
            ]];
    }

    private function defaultDashboard(): string
    {
        $dashboards = array_filter(
            Filament::getCurrentOrDefaultPanel()?->getPages() ?? [],
            static fn (mixed $page): bool => is_string($page)
                && is_subclass_of($page, Dashboard::class)
                && method_exists($page, 'widgetCatalogueId')
                && $page::canAccess(),
        );

        foreach ($dashboards as $page) {
            if ($page::widgetCatalogueId() === 'dashboard') {
                return 'dashboard';
            }
        }

        $first = reset($dashboards);

        abort_if($first === false, 404, 'No available dashboard widget catalogue.');

        return $first::widgetCatalogueId();
    }
}
