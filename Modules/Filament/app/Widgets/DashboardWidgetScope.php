<?php

declare(strict_types=1);

namespace Modules\Filament\Widgets;

use Filament\Pages\Dashboard;

/**
 * Keeps the main dashboard focused on shared widgets. Registered dedicated
 * dashboards own their widgets on every panel where those pages are present.
 * This is a display/assignment rule, not an authorization bypass.
 */
final class DashboardWidgetScope
{
    /**
     * @param array<string, array{owner: string, definition: object}> $eligible
     * @param array<int, mixed> $pages
     * @return array<string, array{owner: string, definition: object}>
     */
    public static function filter(array $eligible, string $dashboard, array $pages): array
    {
        if (! in_array($dashboard, ['dashboard', 'configurable-dashboard'], true) || $eligible === []) {
            return $eligible;
        }

        $dedicatedClasses = self::dedicatedClasses($pages);

        if ($dedicatedClasses === []) {
            return $eligible;
        }

        return array_filter(
            $eligible,
            static fn (array $entry): bool => ! isset($dedicatedClasses[$entry['definition']->capability]),
        );
    }

    /**
     * @param array<int, mixed> $pages
     * @return array<class-string, true>
     */
    private static function dedicatedClasses(array $pages): array
    {
        $classes = [];

        foreach ($pages as $page) {
            if (! is_string($page)
                || ! is_subclass_of($page, Dashboard::class)
                || ! method_exists($page, 'widgetCatalogueId')
                || ! method_exists($page, 'widgetCatalogueAvailable')
                || in_array($page::widgetCatalogueId(), ['dashboard', 'configurable-dashboard'], true)) {
                continue;
            }

            $definitions = method_exists($page, 'widgetCatalogueDefinitions') ? $page::widgetCatalogueDefinitions() : [['available' => $page::widgetCatalogueAvailable()]];
            foreach (array_merge(...array_column(array_values($definitions), 'available')) as $widget) {
                if (is_string($widget) && $widget !== '') {
                    $classes[$widget] = true;
                }
            }
        }

        return $classes;
    }
}
