@php
    $presets = $presets ?? [];
@endphp
@if ($filters->isNotEmpty() || $presets !== [])
    <x-filament::section :heading="__('filament-infrastructure::labels.quick_saved_filters')" collapsible collapsed>
        @if ($presets !== [])
            <div class="flex flex-wrap gap-2" role="group" aria-label="{{ __('filament-infrastructure::labels.predefined_filters') }}">
                @foreach ($presets as $key => $preset)
                    <x-filament::button
                        wire:key="preset-{{ $key }}"
                        color="gray"
                        outlined
                        x-on:click="$wire.set('tableFilters', Object.assign({panel: $wire.tableFilters?.panel ?? {value: null}}, {{ \Illuminate\Support\Js::from($preset['filters']) }}))"
                        >{{ $preset['label'] }}</x-filament::button
                    >
                @endforeach
            </div>
        @endif
        @if ($filters->isNotEmpty())
            <div class="flex flex-wrap gap-2" role="group" aria-label="{{ __('filament-infrastructure::labels.saved_filters') }}">
                @foreach ($filters as $filter)
                    <x-filament::button
                        wire:key="saved-filter-{{ $filter->id }}"
                        color="gray"
                        outlined
                        x-on:click="$wire.set('tableFilters', {{ \Illuminate\Support\Js::from($filter->filters) }})"
                        >{{ $filter->name }}</x-filament::button
                    >
                @endforeach
            </div>
        @endif
        <x-filament::button
            color="danger"
            icon="ri-filter-off-line"
            outlined
            wire:click="removeTableFilters"
            >{{ __('filament-infrastructure::blade.clear_filters') }}</x-filament::button
        >
    </x-filament::section>
@endif
