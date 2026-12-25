<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    @php
        $registry = app(\Modules\Filament\Themes\ThemeRegistry::class);
        $options = $isRequired() ? $registry->appearanceOptions() : ['' => __('Use Platform Default'), ...$registry->appearanceOptions()];
        $appearances = $registry->appearances();
        $statePath = $getStatePath();
    @endphp

    <div
        x-data="{
            search: '',
            labels: {{ \Illuminate\Support\Js::from(array_values($options)) }},
            previewMode: document.documentElement.classList.contains('dark') ? 'dark' : 'light',
        }"
        class="min-w-0 space-y-4">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
            <div class="min-w-0 flex-1 space-y-1.5">
                <label for="{{ $getId() }}-search" class="text-xs font-medium text-gray-700 dark:text-gray-200">{{ __('Find an appearance') }}</label>
                <x-filament::input.wrapper prefix-icon="heroicon-m-magnifying-glass">
                    <x-filament::input
                        type="search"
                        :id="$getId() . '-search'"
                        x-model.debounce.150ms="search"
                        :placeholder="__('Search appearances…')"
                        :disabled="$isDisabled()"
                        autocomplete="off" />
                </x-filament::input.wrapper>
            </div>
            <div
                role="group"
                aria-label="{{ __('Appearance preview mode') }}"
                class="flex w-fit shrink-0 items-center gap-1 rounded-lg border border-gray-200 bg-gray-50 p-1 dark:border-gray-700 dark:bg-gray-800">
                <button
                    type="button"
                    x-on:click="previewMode = 'light'"
                    x-bind:aria-pressed="previewMode === 'light'"
                    x-bind:class="previewMode === 'light' ? 'bg-white text-gray-950 shadow-sm dark:bg-gray-700 dark:text-white' : 'text-gray-600 dark:text-gray-300'"
                    class="rounded-md px-3 py-1.5 text-xs font-semibold transition-colors"
                    @disabled ($isDisabled())>
                    {{ __('Light preview') }}
                </button>
                <button
                    type="button"
                    x-on:click="previewMode = 'dark'"
                    x-bind:aria-pressed="previewMode === 'dark'"
                    x-bind:class="previewMode === 'dark' ? 'bg-white text-gray-950 shadow-sm dark:bg-gray-700 dark:text-white' : 'text-gray-600 dark:text-gray-300'"
                    class="rounded-md px-3 py-1.5 text-xs font-semibold transition-colors"
                    @disabled ($isDisabled())>
                    {{ __('Dark preview') }}
                </button>
            </div>
        </div>

        <div role="radiogroup" aria-label="{{ $getLabel() }}" class="grid min-w-0 grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4">
            @foreach ($options as $key => $label)
                @php
                    $description = $key === '' ? __('Use the administrator’s appearance, with compact sizing enabled.') : $appearances[$key]['description'] ?? '';
                @endphp
                <label
                    wire:key="appearance-{{ $statePath }}-{{ $key === '' ? 'inherit' : $key }}"
                    data-theme-label="{{ $label }}"
                    x-show="!search.trim() || $el.dataset.themeLabel.toLowerCase().includes(search.trim().toLowerCase())"
                    class="group hover:border-primary-400 has-checked:border-primary-500 has-checked:ring-primary-500/25 focus-within:outline-primary-500 dark:hover:border-primary-600 dark:has-checked:border-primary-500 relative flex min-w-0 cursor-pointer flex-col gap-3 rounded-xl border border-gray-200 bg-white p-3 shadow-sm transition-colors focus-within:outline-2 focus-within:outline-offset-2 has-checked:ring-2 has-disabled:cursor-not-allowed has-disabled:opacity-60 dark:border-gray-700 dark:bg-gray-900">
                    <div
                        aria-hidden="true"
                        class="relative flex h-24 gap-2 overflow-hidden rounded-lg border p-2"
                        x-bind:class="previewMode === 'dark' ? 'border-slate-700 bg-slate-900' : 'border-slate-200 bg-slate-100'">
                        <div class="flex w-7 shrink-0 flex-col gap-1 rounded-md p-1.5" x-bind:class="previewMode === 'dark' ? 'bg-slate-800' : 'bg-slate-200'">
                            <span class="h-2 rounded-sm" x-bind:class="previewMode === 'dark' ? 'bg-slate-500' : 'bg-slate-400'"></span>
                            <span class="h-1 rounded-sm" x-bind:class="previewMode === 'dark' ? 'bg-slate-600' : 'bg-slate-300'"></span>
                            <span class="h-1 rounded-sm" x-bind:class="previewMode === 'dark' ? 'bg-slate-600' : 'bg-slate-300'"></span>
                        </div>
                        <div class="flex min-w-0 flex-1 flex-col gap-1.5">
                            <div class="flex h-4 items-center rounded-md px-2" x-bind:class="previewMode === 'dark' ? 'bg-slate-800' : 'bg-white'">
                                <span class="h-1 w-1/2 rounded" x-bind:class="previewMode === 'dark' ? 'bg-slate-600' : 'bg-slate-200'"></span>
                                <span class="bg-primary-500 ms-auto size-1.5 rounded-full"></span>
                            </div>
                            <div class="grid min-h-0 flex-1 grid-cols-2 gap-1.5">
                                <div class="rounded-md p-1.5" x-bind:class="previewMode === 'dark' ? 'bg-slate-800' : 'bg-white'">
                                    <span class="block h-1.5 w-3/4 rounded" x-bind:class="previewMode === 'dark' ? 'bg-slate-600' : 'bg-slate-200'"></span>
                                    <span class="mt-2 block h-1 w-1/2 rounded" x-bind:class="previewMode === 'dark' ? 'bg-slate-700' : 'bg-slate-100'"></span>
                                </div>
                                <div class="rounded-md p-1.5" x-bind:class="previewMode === 'dark' ? 'bg-slate-800' : 'bg-white'">
                                    <span class="block h-1.5 w-2/3 rounded" x-bind:class="previewMode === 'dark' ? 'bg-slate-600' : 'bg-slate-200'"></span>
                                    <span class="mt-2 block h-1 w-3/4 rounded" x-bind:class="previewMode === 'dark' ? 'bg-slate-700' : 'bg-slate-100'"></span>
                                </div>
                            </div>
                        </div>
                        <span class="bg-primary-600 absolute end-2 top-2 flex size-5 items-center justify-center rounded-full text-white opacity-0 shadow-sm transition-opacity group-has-checked:opacity-100">
                            <x-heroicon-m-check class="size-3.5" />
                        </span>
                    </div>
                    <span class="flex min-w-0 items-start gap-2">
                        <input
                            type="radio"
                            name="{{ $statePath }}"
                            value="{{ $key }}"
                            {{ $applyStateBindingModifiers('wire:model') }}="{{ $statePath }}"
                            @checked (($getState() ?? '') === $key)
                            @disabled ($isDisabled())
                            class="text-primary-600 focus:ring-primary-500 dark:checked:bg-primary-500 mt-0.5 size-4 shrink-0 cursor-pointer border-gray-300 dark:border-gray-600 dark:bg-gray-800" />
                        <span class="min-w-0 flex-1">
                            <span class="group-has-checked:text-primary-700 dark:group-has-checked:text-primary-400 block text-sm leading-5 font-semibold text-gray-950 dark:text-gray-100">{{ $label }}</span>
                            <span class="mt-1 block text-xs leading-relaxed text-gray-500 dark:text-gray-400">{{ $description }}</span>
                        </span>
                    </span>
                </label>
            @endforeach
        </div>

        <div
            x-cloak
            x-show="!labels.some((label) => label.toLowerCase().includes(search.trim().toLowerCase()))"
            role="status"
            class="rounded-xl border border-dashed border-gray-300 bg-gray-50 px-4 py-8 text-center text-sm text-gray-600 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-300">
            {{ __('No appearances match your search.') }}
        </div>
        <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('Previews change only the sample. Use Default color mode to set your saved light, dark, or system preference.') }}</p>
    </div>
</x-dynamic-component>
