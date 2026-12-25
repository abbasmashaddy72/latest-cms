<?php

declare(strict_types=1);

namespace Modules\Filament\Widgets;

use Filament\Widgets\Widget;
use Filament\Widgets\WidgetConfiguration;
use LogicException;
use Modules\Base\Contracts\ActorAuthorizer;
use Modules\Base\Contracts\ContextProvider;
use Modules\Base\Contracts\FeatureAccess;
use Modules\Base\Contracts\ModuleAccess;
use Modules\Base\Modules\ModuleDefinition;
use Modules\Base\Modules\ModuleRegistry;
use Modules\Base\Modules\WidgetDefinition;
use Modules\Filament\Contracts\HasWidgetConfiguration;
use Modules\Filament\Contracts\RequiresPageContext;
use Modules\Filament\Contracts\RequiresRecord;

readonly class WidgetCatalogue
{
    public function __construct(private ModuleRegistry $modules, private ModuleAccess $access, private ActorAuthorizer $authorizer, private ContextProvider $contexts) {}

    /** @return array<string, array{owner: string, definition: WidgetDefinition}> */
    public function eligible(string $panel, ?array $onlyIds = null, ?array $onlyClasses = null, ?string $dashboard = null): array
    {
        $context = $this->contexts->current();
        $result = [];
        $seenClasses = [];
        $requested = $onlyIds === null ? null : array_fill_keys(array_filter($onlyIds, 'is_string'), true);
        $requestedClasses = $onlyClasses === null ? null : array_fill_keys(array_filter($onlyClasses, 'is_string'), true);

        if ($requested === [] || $requestedClasses === []) {
            return [];
        }

        $variants = [];
        if ($dashboard !== null) {
            foreach ($this->modules->all() as $module) {
                foreach ($module->widgets as $widget) {
                    if (in_array($dashboard, $widget->dashboards, true)) {
                        $variants[$widget->capability] = true;
                    }
                }
            }
        }

        foreach ($this->modules->all() as $module) {
            if ($this->excludedOnCentral($panel, $module->key)) {
                continue;
            }
            $available = null;

            foreach ($module->widgets as $widget) {
                if (($requested !== null && ! isset($requested[$widget->key]))
                    || ($requestedClasses !== null && ! isset($requestedClasses[$widget->capability]))
                    || ! in_array($panel, $widget->panels, true)
                    || ($dashboard !== null && ($widget->dashboards === []
                        ? isset($variants[$widget->capability])
                        : ! in_array($dashboard, $widget->dashboards, true)))) {
                    continue;
                }

                if (! $this->validImplementation($module, $widget)) {
                    throw new LogicException('Widget implementation must belong to its declaring module: ' . $widget->key);
                }

                // Contextual widgets need their owning page and cannot be mounted on a dashboard.
                if (is_a($widget->capability, RequiresRecord::class, true)
                    || is_a($widget->capability, RequiresPageContext::class, true)) {
                    continue;
                }

                $available ??= $this->access->decide($module->key, $context)->allowed();

                if (! $available) {
                    break;
                }

                if (! app(FeatureAccess::class)->allowsClass($module->key, $widget->capability, 'widget')) {
                    continue;
                }

                foreach ($widget->permissions as $permission) {
                    if (! $this->authorizer->allows($permission, $context)) {
                        continue 2;
                    }
                }

                if (isset($seenClasses[$widget->capability . ':' . json_encode($widget->properties)]) || isset($result[$widget->key])) {
                    continue;
                }

                $seenClasses[$widget->capability . ':' . json_encode($widget->properties)] = true;
                $result[$widget->key] = ['owner' => $module->key, 'definition' => $widget];
            }
        }

        return $result;
    }

    public function allowsClass(string $class, string $panel): bool
    {
        // canView() is invoked once per rendered widget. Computing eligible($panel)
        // here would re-authorize every widget in every module for each invocation.
        $context = $this->contexts->current();

        foreach ($this->modules->all() as $module) {
            if ($this->excludedOnCentral($panel, $module->key)) {
                continue;
            }

            foreach ($module->widgets as $widget) {
                if ($widget->capability !== $class || ! in_array($panel, $widget->panels, true)) {
                    continue;
                }

                if (! $this->access->decide($module->key, $context)->allowed()
                    || ! app(FeatureAccess::class)->allowsClass($module->key, $class, 'widget')) {
                    continue;
                }

                if (! $this->validImplementation($module, $widget)) {
                    throw new LogicException('Widget implementation must belong to its declaring module: ' . $widget->key);
                }

                $allowed = true;

                foreach ($widget->permissions as $permission) {
                    if (! $this->authorizer->allows($permission, $context)) {
                        $allowed = false;

                        break;
                    }
                }

                if ($allowed) {
                    return true;
                }
            }
        }

        return false;
    }

    /** @param list<string> $ids @return list<class-string<Widget>|WidgetConfiguration> */
    public function resolve(array $ids, string $panel): array
    {
        $requestedIds = array_slice(array_unique($ids), 0, 24);
        $eligible = $this->eligible($panel, $requestedIds);
        $classes = [];

        foreach ($requestedIds as $id) {
            $class = $eligible[$id]['definition']->capability ?? null;

            if ($class !== null && $class::canView()) {
                $definition = $eligible[$id]['definition'];
                $classes[] = $definition->properties === [] ? $class : $class::make([
                    ...$definition->properties,
                    'catalogueWidgetId' => $id,
                ]);
            }
        }

        return $classes;
    }

    private function validImplementation(ModuleDefinition $module, WidgetDefinition $widget): bool
    {
        if (! is_subclass_of($widget->capability, Widget::class)) {
            return false;
        }

        if (str_starts_with($widget->capability, 'Modules\\' . $module->moduleName . '\\')) {
            return true;
        }

        if ($widget->properties === [] || ! is_a($widget->capability, HasWidgetConfiguration::class, true)) {
            return false;
        }

        foreach ($module->dependencies as $dependency) {
            $owner = $this->modules->get($dependency);
            if (! str_starts_with($widget->capability, 'Modules\\' . $owner->moduleName . '\\')) {
                continue;
            }

            foreach ($owner->widgets as $shared) {
                if ($shared->capability === $widget->capability && $shared->properties === []
                    && $shared->permissions === $widget->permissions) {
                    return true;
                }
            }

            foreach ($owner->surfaces as $shared) {
                if ($shared->kind === 'widget' && $shared->implementation === $widget->capability
                    && $shared->permissions === $widget->permissions) {
                    return true;
                }
            }
        }

        return false;
    }

    private function excludedOnCentral(string $panel, string $module): bool
    {
        return $panel === 'central'
            && in_array($module, (array) config('filament-infrastructure.central_excluded_widget_modules', []), true);
    }
}
