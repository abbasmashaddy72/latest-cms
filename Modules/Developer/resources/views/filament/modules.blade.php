<x-filament-panels::page>
    <p class="text-sm break-all">{{
        __('developer::blade.scan_source_identity_label', [
            'value_1' => $inventory['source_hash'],
            'value_2' => $inventory['generated_at'],
        ])
    }}</p>
    @foreach ($inventory['modules'] as $key => $module)
        <x-filament::section :heading="$module['module'] . ' · ' . ($module['enabled_globally'] ? 'Enabled' : 'Disabled')" collapsible collapsed>
            <pre class="text-sm break-all whitespace-pre-wrap">{{ json_encode($module, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
        </x-filament::section>
    @endforeach
</x-filament-panels::page>
