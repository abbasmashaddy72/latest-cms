<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    @php
        $statePath = $getStatePath();
        $themes = $getThemes();
    @endphp

    <div x-data="{ previewMode: document.documentElement.classList.contains('dark') ? 'dark' : 'light' }" class="min-w-0 space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="text-xs leading-relaxed text-gray-500 dark:text-gray-400">{{ __('Select a palette. The preview has independent light and dark modes.') }}</p>
            <div
                role="group"
                aria-label="{{ __('Palette preview mode') }}"
                class="flex shrink-0 items-center gap-1 rounded-lg border border-gray-200 bg-gray-50 p-1 dark:border-gray-700 dark:bg-gray-800">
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

        <div role="radiogroup" aria-label="{{ $getLabel() }}" class="grid min-w-0 grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-5">
            @unless ($isRequired())
                <label
                    wire:key="palette-inherit-{{ $statePath }}"
                    class="group hover:border-primary-400 has-checked:border-primary-500 has-checked:ring-primary-500/25 focus-within:outline-primary-500 dark:hover:border-primary-600 relative flex min-w-0 cursor-pointer flex-col gap-2 rounded-xl border border-gray-200 bg-white p-3 shadow-sm transition-colors focus-within:outline-2 focus-within:outline-offset-2 has-checked:ring-2 has-disabled:cursor-not-allowed has-disabled:opacity-60 dark:border-gray-700 dark:bg-gray-900">
                    <div
                        aria-hidden="true"
                        class="relative flex h-20 gap-2 rounded-lg border p-2"
                        x-bind:class="previewMode === 'dark' ? 'border-slate-700 bg-slate-900' : 'border-slate-200 bg-slate-100'">
                        <span class="w-6 shrink-0 rounded-md" x-bind:class="previewMode === 'dark' ? 'bg-slate-600' : 'bg-slate-400'"></span>
                        <div class="flex min-w-0 flex-1 flex-col gap-1.5">
                            <span class="h-3 rounded" x-bind:class="previewMode === 'dark' ? 'bg-slate-700' : 'bg-white'"></span>
                            <div class="grid flex-1 grid-cols-2 gap-1.5">
                                <span class="rounded" x-bind:class="previewMode === 'dark' ? 'bg-slate-700' : 'bg-white'"></span>
                                <span class="rounded" x-bind:class="previewMode === 'dark' ? 'bg-slate-700' : 'bg-white'"></span>
                            </div>
                        </div>
                        <span class="bg-primary-600 absolute end-2 top-2 flex size-5 items-center justify-center rounded-full text-white opacity-0 group-has-checked:opacity-100"><x-heroicon-m-check class="size-3.5" /></span>
                    </div>
                    <span class="flex min-w-0 items-start gap-2">
                        <input
                            type="radio"
                            name="{{ $statePath }}"
                            value=""
                            {{ $applyStateBindingModifiers('wire:model') }}="{{ $statePath }}"
                            @checked (blank($getState()))
                            @disabled ($isDisabled())
                            class="text-primary-600 focus:ring-primary-500 dark:checked:bg-primary-500 mt-0.5 size-4 shrink-0 border-gray-300 dark:border-gray-600 dark:bg-gray-800" />
                        <span class="min-w-0 flex-1">
                            <span class="group-has-checked:text-primary-700 dark:group-has-checked:text-primary-400 block text-sm font-semibold text-gray-950 dark:text-gray-100">{{ __('Use Platform Default') }}</span>
                            <span class="mt-1 block text-xs text-gray-500 dark:text-gray-400">{{ __('Use the administrator’s palette.') }}</span>
                        </span>
                    </span>
                </label>
            @endunless

            @foreach ($themes as $key => $theme)
                @php
                    $primary = $theme['primary'] ?? '#2563eb';
                    $primary = is_string($primary) && preg_match('/^#[0-9a-fA-F]{6}$/', $primary) ? $primary : '#2563eb';
                @endphp
                <label
                    wire:key="palette-{{ $statePath }}-{{ $key }}"
                    class="group hover:border-primary-400 has-checked:border-primary-500 has-checked:ring-primary-500/25 focus-within:outline-primary-500 dark:hover:border-primary-600 relative flex min-w-0 cursor-pointer flex-col gap-2 rounded-xl border border-gray-200 bg-white p-3 shadow-sm transition-colors focus-within:outline-2 focus-within:outline-offset-2 has-checked:ring-2 has-disabled:cursor-not-allowed has-disabled:opacity-60 dark:border-gray-700 dark:bg-gray-900">
                    <div
                        aria-hidden="true"
                        class="relative flex h-20 gap-2 rounded-lg border p-2"
                        x-bind:class="previewMode === 'dark' ? 'border-slate-700 bg-slate-900' : 'border-slate-200 bg-slate-100'">
                        <svg class="h-full w-6 shrink-0" viewBox="0 0 24 64" preserveAspectRatio="none" focusable="false" aria-hidden="true"><rect x="0" y="0" width="24" height="64" rx="5" fill="{{ $primary }}" /></svg>
                        <div class="flex min-w-0 flex-1 flex-col gap-1.5">
                            <span class="h-3 rounded" x-bind:class="previewMode === 'dark' ? 'bg-slate-700' : 'bg-white'"></span>
                            <div class="grid min-h-0 flex-1 grid-cols-2 gap-1.5">
                                <span class="rounded" x-bind:class="previewMode === 'dark' ? 'bg-slate-700' : 'bg-white'"></span>
                                <span class="rounded" x-bind:class="previewMode === 'dark' ? 'bg-slate-700' : 'bg-white'"></span>
                            </div>
                            <svg class="h-2 w-10 shrink-0" viewBox="0 0 40 8" focusable="false" aria-hidden="true"><rect width="40" height="8" rx="4" fill="{{ $primary }}" /></svg>
                        </div>
                        <span class="bg-primary-600 absolute end-2 top-2 flex size-5 items-center justify-center rounded-full text-white opacity-0 group-has-checked:opacity-100"><x-heroicon-m-check class="size-3.5" /></span>
                    </div>
                    <span class="flex min-w-0 items-start gap-2">
                        <input
                            type="radio"
                            name="{{ $statePath }}"
                            value="{{ $key }}"
                            {{ $applyStateBindingModifiers('wire:model') }}="{{ $statePath }}"
                            @checked ($getState() === $key)
                            @disabled ($isDisabled())
                            class="text-primary-600 focus:ring-primary-500 dark:checked:bg-primary-500 mt-0.5 size-4 shrink-0 border-gray-300 dark:border-gray-600 dark:bg-gray-800" />
                        <span class="group-has-checked:text-primary-700 dark:group-has-checked:text-primary-400 min-w-0 flex-1 text-sm font-semibold text-gray-950 dark:text-gray-100">{{ $theme['label'] }}</span>
                    </span>
                </label>
            @endforeach
        </div>
    </div>
</x-dynamic-component>
