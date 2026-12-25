
@props([
    'icon',
    'theme',
])

@php
    $label = __("filament-panels::layout.actions.theme_switcher.{$theme}.label");
@endphp

<button
    type="button"
    aria-label="{{ $label }}"
    x-bind:aria-pressed="theme === @js($theme)"
    x-bind:class="
        theme === @js($theme)
            ? '!bg-blue-600 !text-white shadow-sm dark:!bg-blue-500 dark:!text-white'
            : 'bg-transparent text-gray-500 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-400 dark:hover:bg-gray-800 dark:hover:text-white'
    "
    x-on:click="theme = @js($theme)"
    x-tooltip="{
        content: @js($label),
        theme: $store.theme,
    }"
    class="flex size-9 items-center justify-center rounded-lg outline-none transition-colors duration-150 focus-visible:ring-2 focus-visible:ring-blue-500 focus-visible:ring-offset-2 dark:focus-visible:ring-offset-gray-900"
>
    <x-filament::icon
        :alias="'panels::theme-switcher.' . $theme . '-button'"
        :icon="$icon"
        class="size-5"
    />
</button>
