<x-filament-panels::page>
    <x-filament::section :heading="__('developer::blade.monitor_status_heading', ['value_1' => \Illuminate\Support\Str::headline($monitor)])">
        <p class="text-sm text-gray-500">{{ __('developer::blade.dashboard_snapshot_scope_notice', ['value_1' => $measuredAt]) }}</p>
        <pre
            class="mt-3 overflow-x-auto text-sm break-words whitespace-pre-wrap"
            >{{ json_encode($summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) }}</pre
        >
    </x-filament::section>
    <x-filament::section heading="{{ __('developer::blade.additional_information_heading') }}">
        <pre
            class="overflow-x-auto text-sm break-words whitespace-pre-wrap"
            >{{ json_encode($extra, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) }}</pre
        >
        <p class="mt-2 text-sm text-gray-500">{{ __('developer::blade.native_dashboard_access_notice') }}</p>
    </x-filament::section>
</x-filament-panels::page>
