<?php

declare(strict_types=1);
use Modules\Filament\Central\Pages\Dashboard;

return [
    // Panel-wide safety fence for modules not yet verified in central sessions.
    // Accounting is intentionally allowed here: the Account Dashboard owns its widgets.
    // Main-dashboard placement is controlled separately by DashboardWidgetScope.
    'central_excluded_widget_modules' => ['cms', 'crm', 'hrm', 'incore', 'inhealth', 'inlife', 'inmotor', 'insme', 'portal'],
    'table_performance' => [
        'enabled' => true,
        'panels' => [], // Empty applies to every panel.
        // Livewire table component class => false, or ['lazy_loaded' => true, 'simple_pagination' => true].
        'tables' => [],
    ],
    // Global internal mobile UI, shared by every panel using FilamentPlugin.
    'mobile_ui' => [
        'enabled' => null, // Detect the device automatically. False disables mobile UI.
        'panels' => [], // Empty: every panel. Or specify panel IDs.
        'quick_create_panels' => ['insure360'], // QuickCreate is currently installed on this panel.
        'touch_targets' => true,
        'thumb_alignment' => true,
        'stacked_tables' => false,
        'slide_over_modals' => true, // Mobile defaults via ActionModalPresentation.
        'disable_create_another' => false,
        'items' => [
            '*' => [], // Add ['label' => 'Reports', 'url' => '/...', 'icon' => 'heroicon-o-chart-bar', 'active_path' => '...', 'position' => 'before|after'].
            // 'insure360' => [], // Optional panel-specific shortcuts (kept between Dashboard and Create).
        ],
    ],
    'dashboard' => [
        'auto_stat_layout' => [
            'enabled' => true,
            'max_columns' => 3,
            // Only declare widgets whose card count is fixed. Dynamic widgets retain the native layout.
            'compact_widgets' => [],
            'dashboards' => [Dashboard::class => true],
        ],
        'widgets' => [
            'central' => [],
            'tenant' => [],
            'insure360' => [],
        ],
    ],
];
