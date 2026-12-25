@php ($label = ucfirst(str_replace('_', ' ', (string) $key)))
@if (is_array($value))
    <section class="space-y-3 rounded-lg border border-gray-200 p-4 dark:border-gray-700">
        <h3 class="font-medium text-gray-900 dark:text-white">{{ $label }}</h3>
        @foreach ($value as $subKey => $subValue)
            @include ('filament-infrastructure::modals.data-item', ['key' => $subKey, 'value' => $subValue])
        @endforeach
    </section>
@else
    <div class="flex flex-wrap items-center justify-between gap-2 text-sm">
        <span class="text-gray-600 dark:text-gray-300">{{ $label }}</span>
        <span class="font-medium break-words text-gray-900 dark:text-white">{{ $value ?? __('filament-infrastructure::actions.modal.not_available') }}</span>
    </div>
@endif
