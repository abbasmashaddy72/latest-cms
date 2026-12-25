<x-filament-panels::page>
    <div
        x-data="{}"
        x-on:insure360-theme-saved.window="
            if ($event.detail.resetBrowserMode || ($event.detail.modeChanged && !$event.detail.mode)) {
                localStorage.removeItem('filament:theme:mode');
                localStorage.removeItem('theme');
            } else if ($event.detail.modeChanged && ['system', 'light', 'dark'].includes($event.detail.mode)) {
                localStorage.setItem('filament:theme:mode', $event.detail.mode);
                localStorage.setItem('theme', $event.detail.mode);
            }
            window.location.reload();
        "
        class="space-y-6 pb-20">
        <header class="flex flex-wrap items-start justify-between gap-4 rounded-xl border border-gray-200 bg-white p-5 shadow-sm sm:p-6 dark:border-gray-800 dark:bg-gray-900">
            <div class="max-w-2xl space-y-2">
                <h2 class="text-lg font-semibold tracking-tight text-gray-950 dark:text-white">{{ __('Personal appearance') }}</h2>
                <p class="text-sm leading-relaxed text-gray-600 dark:text-gray-400">
                    {{
                        __(
                            'Set your personal Color Palette and Theme. These preferences override platform defaults without changing other users’ settings.',
                        )
                    }}
                </p>
            </div>
            <div class="bg-primary-50 text-primary-700 dark:bg-primary-950 dark:text-primary-300 flex size-10 shrink-0 items-center justify-center rounded-lg">
                <x-heroicon-o-swatch class="size-5" />
            </div>
        </header>

        <form wire:submit="save" class="space-y-5">
            {{ $this->form }}

            <footer
                class="sticky bottom-3 z-20 flex flex-col gap-3 rounded-xl border border-gray-200 bg-white/95 p-3 shadow-md backdrop-blur-md sm:flex-row sm:items-center sm:justify-between sm:p-4 dark:border-gray-700 dark:bg-gray-900/95">
                <p class="text-xs leading-relaxed text-gray-500 dark:text-gray-400">
                    {{
                        __(
                            'Changes apply after saving. Your browser’s explicit light or dark setting is retained unless you change the color mode.',
                        )
                    }}
                </p>
                <div class="flex flex-wrap gap-2 sm:shrink-0">
                    <x-filament::button
                        type="button"
                        color="gray"
                        icon="heroicon-o-arrow-path"
                        wire:click="resetTheme"
                        wire:confirm="Restore your personal palette, appearance, and browser mode defaults?"
                        wire:loading.attr="disabled"
                        wire:target="resetTheme,save">
                        {{ __('Restore defaults') }}
                    </x-filament::button>
                    <x-filament::button type="submit" icon="heroicon-o-check" wire:loading.attr="disabled" wire:target="save,resetTheme">
                        {{ __('Save preferences') }}
                    </x-filament::button>
                </div>
            </footer>
        </form>
    </div>
</x-filament-panels::page>
