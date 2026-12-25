<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    @php ([$minimum, $maximum, $default, $step, $unit] = $getRange())
    <div x-data="{ value: $wire.$entangle('{{ $getStatePath() }}').live }" class="flex items-center gap-4">
        <input
            type="range"
            id="{{ $getId() }}"
            min="{{ $minimum }}"
            max="{{ $maximum }}"
            step="{{ $step }}"
            x-model.number="value"
            @disabled ($isDisabled())
            class="accent-primary-600 w-full"
            aria-label="{{ $getLabel() }}" />
        <output
            for="{{ $getId() }}"
            class="min-w-20 text-end text-sm tabular-nums"
            x-text="({{ $unit === '%' ? 'Math.round(Number(value ?? ' . $default . ') * 100)' : 'Number(value ?? ' . $default . ')' }}) + ' {{ $unit }}'"></output>
    </div>
</x-dynamic-component>
