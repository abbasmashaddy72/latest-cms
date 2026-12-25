@props (['label' => __('filament-infrastructure::blade.select'), 'options' => [], 'position' => 'auto'])

<div
    x-data="{
    open: false,
    search: '',
    position: '{{ $position }}',
    focusInput() {
        this.$nextTick(() => this.$refs.search?.focus());
    },
    filtered() {
        return Object.entries({{ \Illuminate\Support\Js::from($options) }}).filter(([key, value]) =>
            value.toLowerCase().includes(this.search.toLowerCase())
        );
    },
    dropdownPos() {
        if (this.position !== 'auto') return this.position;

        const rect = this.$el.getBoundingClientRect();
        const spaceBelow = window.innerHeight - rect.bottom;
        return spaceBelow < 250 ? 'top' : 'bottom';
    }
}"
    @click.away="open = false"
    class="relative">
    <label class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300">{{ $label }}</label>

    <div
        class="w-full cursor-pointer rounded-md border border-gray-300 bg-white p-2 text-sm dark:bg-gray-800 dark:text-white"
        @click="
            open = true;
            focusInput();
        ">
        <span
            x-text="$wire.{{ $attributes->wire('model')->value() }} ? {{ \Illuminate\Support\Js::from($options) }}[$wire.{{ $attributes->wire('model')->value() }}] : {{ \Illuminate\Support\Js::from(__('filament-infrastructure::blade.select')) }}"></span>
    </div>

    <div
        x-show="open"
        x-transition
        x-cloak
        :class="dropdownPos() === 'top' ? 'bottom-full mb-1' : 'top-full mt-1'"
        class="absolute z-50 w-full rounded-md border border-gray-300 bg-white shadow-md dark:border-gray-700 dark:bg-gray-800">
        <input
            x-ref="search"
            x-model="search"
            type="text"
            :placeholder="__('filament-infrastructure::blade.search')"
            class="w-full border-b border-gray-200 p-2 text-sm focus:outline-none dark:bg-gray-700 dark:text-white" />

        <ul class="max-h-60 overflow-y-auto text-sm">
            <template x-for="[value, label] in filtered()" :key="value">
                <li
                    @click="$wire.set('{{ $attributes->wire('model')->value() }}', value); open = false"
                    class="cursor-pointer p-2 text-sm hover:bg-gray-100 dark:hover:bg-gray-700"
                    x-text="label"></li>
            </template>
            <li x-show="filtered().length === 0" class="p-2 text-gray-400">{{ __('filament-infrastructure::blade.no_matches_found') }}</li>
        </ul>
    </div>
</div>
