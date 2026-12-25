
@php
    $plugin = filament('awcodes/light-switch');
    $alignment = $plugin->getPosition()->value;
@endphp

@if (
    filament()->hasDarkMode() &&
    (! filament()->hasDarkModeForced()) &&
    $plugin->shouldShowSwitcher()
)
    <div
        @class([
            'auth-theme-switcher fixed inset-x-0 top-0 z-50 flex w-full items-center px-4 py-3',
            'justify-start' => str_contains($alignment, 'left'),
            'justify-end' => str_contains($alignment, 'right'),
            'justify-center' => str_contains($alignment, 'center'),
        ])
    >
        <div
            x-data="{
                theme: null,

                init() {
                    this.theme = localStorage.getItem('filament:theme:mode')
                        || localStorage.getItem('theme')
                        || @js(filament()->getDefaultThemeMode()->value)

                    $dispatch('theme-changed', this.theme)

                    $watch('theme', (theme) => {
                        $dispatch('theme-changed', theme)
                    })
                },
            }"
            class="fi-theme-switcher grid grid-flow-col items-center gap-1 rounded-xl bg-white/90 p-1 shadow-sm ring-1 ring-gray-950/5 backdrop-blur-sm dark:bg-gray-900/90 dark:ring-white/10"
            data-focus="light-switch"
        >
            <x-light-switch::button
                icon="heroicon-m-sun"
                theme="light"
            />

            <x-light-switch::button
                icon="heroicon-m-moon"
                theme="dark"
            />

            <x-light-switch::button
                icon="heroicon-m-computer-desktop"
                theme="system"
            />
        </div>
    </div>
@endif
