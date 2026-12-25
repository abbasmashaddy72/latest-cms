<x-filament-panels::page>
    @livewire (\Modules\Filament\Widgets\StatisticsOverview::class,
        [
            'statistics' => [
                [
                    'label' => __('security::blade.operational_event_retention'),
                    'value' => $retention['eligible'],
                    'description' => __('security::blade.events_currently_meet_the'),
                    'color' => 'warning',
                    'icon' => 'heroicon-o-clock'
                ],
                [
                    'label' => __('security::dashboard.statistics.protected_events'),
                    'value' => $retention['protected'],
                    'description' => __('security::blade.security_retention_protection_notice'),
                    'color' => 'info',
                    'icon' => 'heroicon-o-shield-check'
                ]
            ]
        ],
        key('security-retention-statistics'))
    <x-filament::section :heading="__('security::navigations.security_operations_retention_heading')">
        <p class="text-sm">{{ __('security::blade.security_cleanup_scope_notice') }}</p>
    </x-filament::section>
</x-filament-panels::page>
