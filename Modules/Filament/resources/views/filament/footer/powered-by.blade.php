<div
    x-cloak
    x-show="$store.sidebar.isOpen"
    x-transition:enter="fadeIn"
    x-transition:leave="fadeOut"
    class="flex min-w-0 flex-col items-center justify-center gap-2 px-3 py-4 text-center">
    <div class="flex min-w-0 flex-wrap items-center justify-center gap-x-3 gap-y-1">
        <span class="text-sm text-gray-600 dark:text-gray-300">{{ __('filament-infrastructure::blade.developed_by') }} <strong>{{ config('custom.central_name') }}</strong></span>
        <span class="border-l-2 border-gray-400 pl-4 text-sm text-gray-600 dark:text-gray-300">{{ __('filament-infrastructure::blade.version') }} <strong>{{ config('custom.version') }}</strong></span>
    </div>

    @if (tenant())
        <x-whatsapp-support />
    @endif
</div>
