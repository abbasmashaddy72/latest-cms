<?php

declare(strict_types=1);

namespace Modules\Filament\Widgets;

use Filament\Facades\Filament;
use Filament\Widgets\Widget;
use Filament\Widgets\WidgetConfiguration;
use Illuminate\Support\Facades\Schema;
use Modules\Base\Contracts\ActorAuthorizer;
use Modules\Base\Contracts\ContextProvider;
use Modules\Base\Modules\WidgetDefinition;
use Modules\Filament\Models\DashboardGlobalLayout;
use Modules\Filament\Models\DashboardLayout;

readonly class DashboardComposition
{
    public function __construct(private WidgetCatalogue $catalogue, private ContextProvider $contexts, private ActorAuthorizer $authorizer) {}

    public function selected(string $panel): array
    {
        $context = $this->contexts->current();
        $defaults = config('filament-infrastructure.dashboard.widgets.' . $panel, []);

        if ($context->actor->id === null || ! $this->matchesPanel($panel)) {
            return [];
        }
        $layout = Schema::hasTable('dashboard_layouts') ? DashboardLayout::query()
            ->where('user_id', $context->actor->id)
            ->where('panel', $panel)
            ->first() : null;
        $ids = $layout !== null && $layout->schema_version === 1
            ? $layout->widget_ids
            : $this->globalDefaults($panel, $defaults);

        // No dashboard widgets means no module, entitlement or permission checks are needed.
        // Previously even an empty selection scanned the complete widget catalogue.
        if (! is_array($ids) || ($ids === [] && $layout === null)) {
            $ids = array_keys($this->catalogue->eligible($panel));
        }
        $ids = array_filter($ids, 'is_string');

        if ($ids === []) {
            return [];
        }
        $eligible = $this->catalogue->eligible($panel, $ids);

        return array_values(array_slice(array_unique(array_filter($ids, fn ($id): bool => isset($eligible[$id]))), 0, 24));
    }

    /** @return list<string> */
    public function selectedGlobal(string $panel): array
    {
        $context = $this->contexts->current();
        abort_unless($this->matchesPanel($panel) && $context->tenantId === null, 403);

        $ids = $this->globalDefaults($panel, config('filament-infrastructure.dashboard.widgets.' . $panel, []));
        $eligible = $this->catalogue->eligible($panel, $ids === [] ? null : $ids);

        return $ids === [] ? array_keys($eligible) : $this->validDashboardIds($ids, $eligible);
    }

    /** @param list<string> $ids */
    public function saveGlobal(string $panel, array $ids): void
    {
        $this->authorizeGlobal($panel);
        validator(['ids' => $ids], [
            'ids' => ['array', 'list', 'max:24'],
            'ids.*' => ['required', 'string', 'distinct', 'max:120'],
        ])->validate();
        $eligible = $this->catalogue->eligible($panel, $ids);
        abort_unless(array_diff($ids, array_keys($eligible)) === [], 403, 'The selected widgets are not available.');
        DashboardGlobalLayout::query()
            ->updateOrCreate(['panel' => $panel], [
                'widget_ids' => array_values($ids),
                'schema_version' => 1,
            ]);
    }

    public function resetGlobal(string $panel): void
    {
        $this->authorizeGlobal($panel);
        DashboardGlobalLayout::query()->where('panel', $panel)->delete();
    }

    public function widgets(string $panel): array
    {
        $selected = $this->selected($panel);

        // resolve() performs authorization across the catalogue; skip it when no
        // widget can be rendered, without changing any decision for selected widgets.
        return $selected === [] ? [] : $this->catalogue->resolve($selected, $panel);
    }

    public function save(string $panel, array $ids): void
    {
        $context = $this->contexts->current();
        abort_unless($this->matchesPanel($panel) && $this->authorizer->allows('manage_dashboard_layout', $context), 403);
        validator(['panel' => $panel, 'ids' => $ids], [
            'panel' => ['required', 'string', 'max:80'],
            'ids' => ['array', 'list', 'max:24'],
            'ids.*' => ['required', 'string', 'distinct', 'max:120'],
        ])->validate();
        $eligible = $this->catalogue->eligible($panel, $ids);
        abort_unless(array_diff($ids, array_keys($eligible)) === [], 403, 'A selected widget is no longer available.');
        DashboardLayout::query()->updateOrCreate(['user_id' => $context->actor->id, 'panel' => $panel], ['widget_ids' => array_values($ids), 'schema_version' => 1]);
    }

    public function reset(string $panel): void
    {
        $context = $this->contexts->current();
        abort_unless($this->matchesPanel($panel) && $this->authorizer->allows('manage_dashboard_layout', $context), 403);
        DashboardLayout::query()
            ->where('user_id', $context->actor->id)
            ->where('panel', $panel)
            ->delete();
    }

    /** @return array<string, array{owner: string, definition: WidgetDefinition}> */
    public function availableForDashboard(string $panel, string $dashboard, array $allowedClasses): array
    {
        abort_unless($this->matchesPanel($panel), 403);

        // ConfigurableDashboard starts with the panel catalogue. Every other
        // dashboard uses its explicit allowlist, including the central home.
        $eligible = $allowedClasses === [] && $dashboard === 'configurable-dashboard'
            ? $this->catalogue->eligible($panel, dashboard: $dashboard)
            : $this->catalogue->eligible($panel, null, $allowedClasses, $dashboard);

        // Widgets assigned to their own registered dashboards must not appear
        // on the main dashboard. This also filters previously saved layouts.
        return DashboardWidgetScope::filter(
            $eligible,
            $dashboard,
            Filament::getCurrentOrDefaultPanel()?->getPages() ?? [],
        );
    }

    /** @return list<string> */
    public function selectedForDashboard(string $panel, string $dashboard, array $defaults, array $allowed): array
    {
        if (! $this->matchesPanel($panel)) {
            return [];
        }

        $eligible = $this->availableForDashboard($panel, $dashboard, $allowed);
        $ids = $this->storedDashboardIds($panel, $dashboard, $defaults, $eligible);

        return $this->validDashboardIds($ids, $eligible);
    }

    /** @return list<string> */
    public function selectedGlobalForDashboard(string $panel, string $dashboard, array $defaults, array $allowed): array
    {
        abort_unless($this->matchesPanel($panel) && $this->contexts->current()->tenantId === null, 403);

        $eligible = $this->availableForDashboard($panel, $dashboard, $allowed);

        return $this->validDashboardIds(
            $this->globalDashboardIds($panel, $dashboard, $defaults, $eligible),
            $eligible,
        );
    }

    /** @return list<class-string<Widget>|WidgetConfiguration> */
    public function widgetsForDashboard(string $panel, string $dashboard, array $defaults, array $allowed): array
    {
        $ids = $this->selectedForDashboard($panel, $dashboard, $defaults, $allowed);

        return $ids === [] ? [] : $this->catalogue->resolve($ids, $panel);
    }

    /** @param list<string> $ids */
    public function saveForDashboard(string $panel, string $dashboard, array $ids, array $allowed): void
    {
        $context = $this->contexts->current();
        abort_unless($this->matchesPanel($panel) && $this->authorizer->allows('manage_dashboard_layout', $context), 403);
        $this->validateDashboardIds($panel, $dashboard, $ids, $allowed);

        DashboardLayout::query()
            ->updateOrCreate(
                ['user_id' => $context->actor->id, 'panel' => $this->dashboardStorageKey($panel, $dashboard)],
                ['widget_ids' => $ids, 'schema_version' => 1],
            );
    }

    /** @param list<string> $ids */
    public function saveGlobalForDashboard(string $panel, string $dashboard, array $ids, array $allowed): void
    {
        $this->authorizeGlobal($panel);
        $this->validateDashboardIds($panel, $dashboard, $ids, $allowed);

        DashboardGlobalLayout::query()->updateOrCreate(
            ['panel' => $this->dashboardStorageKey($panel, $dashboard)],
            ['widget_ids' => $ids, 'schema_version' => 1],
        );
    }

    public function resetForDashboard(string $panel, string $dashboard): void
    {
        $context = $this->contexts->current();
        abort_unless($this->matchesPanel($panel) && $this->authorizer->allows('manage_dashboard_layout', $context), 403);

        $keys = [$this->dashboardStorageKey($panel, $dashboard)];
        if ($panel === 'insure360' && $dashboard === 'dashboard') {
            $keys[] = 'insure360:overall-dashboard';
        }
        DashboardLayout::query()
            ->where('user_id', $context->actor->id)
            ->whereIn('panel', $keys)
            ->delete();
    }

    public function resetGlobalForDashboard(string $panel, string $dashboard): void
    {
        $this->authorizeGlobal($panel);

        DashboardGlobalLayout::query()->where('panel', $this->dashboardStorageKey($panel, $dashboard))->delete();
    }

    private function globalDefaults(string $panel, mixed $defaults): array
    {
        $ids = is_array($defaults) ? $defaults : [];

        if ($this->contexts->current()->tenantId !== null || ! Schema::connection(config('base.central_connection'))->hasTable('dashboard_global_layouts')) {
            return $ids;
        }
        $layout = DashboardGlobalLayout::query()->where('panel', $panel)->first();

        return $layout !== null && $layout->schema_version === 1 && is_array($layout->widget_ids)
            ? $layout->widget_ids : $ids;
    }

    private function authorizeGlobal(string $panel): void
    {
        $context = $this->contexts->current();
        abort_unless($this->matchesPanel($panel) && $context->tenantId === null
            && $this->authorizer->allows('manage_global_dashboard_layout', $context), 403);
    }

    private function matchesPanel(string $panel): bool
    {
        $current = Filament::getCurrentOrDefaultPanel();
        $context = $this->contexts->current();

        return $context->actor->id !== null && $current !== null && $current->getId() === $panel && $current->getAuthGuard() === $context->actor->guard && $context->actor->guard === ($context->tenantId === null ? 'web' : 'tenant');
    }

    private function storedDashboardIds(string $panel, string $dashboard, array $defaults, array $eligible): array
    {
        $key = $this->dashboardStorageKey($panel, $dashboard);
        $userId = $this->contexts->current()->actor->id;

        if (Schema::hasTable('dashboard_layouts')) {
            $keys = [$key];
            $isTenantHome = $panel === 'insure360' && $dashboard === 'dashboard';

            if ($isTenantHome) {
                $keys[] = 'insure360:overall-dashboard';
            }

            if ($this->isLegacyDashboard($dashboard)) {
                $keys[] = $panel;
            }

            $layouts = DashboardLayout::query()
                ->where('user_id', $userId)
                ->whereIn('panel', $keys)
                ->get()
                ->keyBy('panel');

            foreach ($keys as $layoutKey) {
                $layout = $layouts->get($layoutKey);
                if ($layout === null || $layout->schema_version !== 1 || ! is_array($layout->widget_ids)) {
                    continue;
                }

                $compatible = $this->validDashboardIds($layout->widget_ids, $eligible);
                // Older home layouts may contain only widgets now owned by another dashboard.
                if ($compatible !== [] || $layout->widget_ids === [] || ($layoutKey === $key && ! $isTenantHome)) {
                    return $compatible;
                }
            }
        }

        return $this->globalDashboardIds($panel, $dashboard, $defaults, $eligible);
    }

    private function globalDashboardIds(string $panel, string $dashboard, array $defaults, array $eligible): array
    {
        $initial = $this->defaultWidgetIds($defaults, $eligible);

        if ($initial === [] && $defaults === [] && $dashboard === 'configurable-dashboard') {
            $initial = array_keys($eligible);
        }

        if ($this->contexts->current()->tenantId !== null
            || ! Schema::connection(config('base.central_connection'))->hasTable('dashboard_global_layouts')) {
            return $initial;
        }

        $global = DashboardGlobalLayout::query()->where('panel', $this->dashboardStorageKey($panel, $dashboard))->first();

        if ($global !== null && $global->schema_version === 1 && is_array($global->widget_ids)) {
            $compatible = $this->validDashboardIds($global->widget_ids, $eligible);

            if ($compatible !== [] || $global->widget_ids === [] || $panel !== 'insure360' || $dashboard !== 'dashboard') {
                return $compatible;
            }
        }

        if ($this->isLegacyDashboard($dashboard)) {
            $legacy = DashboardGlobalLayout::query()->where('panel', $panel)->first();

            if ($legacy !== null && $legacy->schema_version === 1 && is_array($legacy->widget_ids)) {
                $compatible = $this->validDashboardIds($legacy->widget_ids, $eligible);

                if ($compatible !== [] || $legacy->widget_ids === []) {
                    return $compatible;
                }
            }
        }

        return $initial;
    }

    private function defaultWidgetIds(array $defaults, array $eligible): array
    {
        $byClass = [];

        foreach ($eligible as $id => $entry) {
            $byClass[$entry['definition']->capability] ??= $id;
        }

        return array_values(array_unique(array_filter(array_map(
            static fn (string $class): ?string => $byClass[$class] ?? null,
            $defaults,
        ))));
    }

    private function validDashboardIds(array $ids, array $eligible): array
    {
        return array_values(array_slice(array_unique(array_filter(
            $ids,
            static fn (mixed $id): bool => is_string($id) && isset($eligible[$id]),
        )), 0, 24));
    }

    private function validateDashboardIds(string $panel, string $dashboard, array $ids, array $allowed): void
    {
        validator(['ids' => $ids], [
            'ids' => ['array', 'list', 'max:24'],
            'ids.*' => ['required', 'string', 'distinct', 'max:120'],
        ])->validate();

        $eligible = $this->availableForDashboard($panel, $dashboard, $allowed);
        abort_unless(array_diff($ids, array_keys($eligible)) === [], 403, 'A selected widget is unavailable on this dashboard.');
    }

    private function dashboardStorageKey(string $panel, string $dashboard): string
    {
        abort_unless(preg_match('/^[a-z][a-z0-9-]*$/D', $dashboard) === 1, 403);
        $key = $panel . ':' . $dashboard;
        abort_unless(strlen($key) <= 80, 403);

        return $key;
    }

    private function isLegacyDashboard(string $dashboard): bool
    {
        return in_array($dashboard, ['dashboard', 'configurable-dashboard'], true);
    }
}
