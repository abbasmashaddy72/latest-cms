@if ($useFilamentButtons ?? false)
    <x-filament::button
        :size="$buttonConfig['size'] ?? 'sm'"
        :color="$buttonConfig['color'] ?? 'gray'"
        :tag="$href ? 'a' : 'button'"
        :href="$href"
        :target="$href ? $buttonConfig['target'] ?? '_blank' : null"
        :class="$buttonClass"
        :rel="$href ? 'noopener noreferrer' : null">
        {{ $buttonLabel }}
    </x-filament::button>
@else
    @php
        $sizes = ['xs' => 'px-2 py-1 text-xs', 'sm' => 'px-3 py-2 text-sm', 'md' => 'px-4 py-2 text-sm', 'lg' => 'px-4 py-3 text-base', 'xl' => 'px-5 py-3 text-lg'];
        $colors = [
            'primary' => 'bg-blue-600 text-white hover:bg-blue-500',
            'success' => 'bg-green-600 text-white hover:bg-green-500',
            'danger' => 'bg-red-600 text-white hover:bg-red-500',
            'info' => 'bg-sky-600 text-white hover:bg-sky-500',
            'warning' => 'bg-amber-500 text-gray-950 hover:bg-amber-400',
            'gray' => 'bg-gray-100 text-gray-900 hover:bg-gray-200 dark:bg-gray-700 dark:text-gray-100 dark:hover:bg-gray-600',
        ];
        $classes =
            $buttonClass .
            ' rounded-lg font-semibold focus-visible:outline-2 focus-visible:outline-offset-2 ' .
            ($sizes[$buttonConfig['size'] ?? 'sm'] ?? $sizes['sm']) .
            ' ' .
            ($colors[$buttonConfig['color'] ?? 'gray'] ?? $colors['gray']);
    @endphp
    @if ($href)
        <a class="{{ $classes }}" href="{{ $href }}" target="{{ $buttonConfig['target'] ?? '_blank' }}" rel="noopener noreferrer">{{ $buttonLabel }}</a>
    @else
        <button type="button" class="{{ $classes }}">{{ $buttonLabel }}</button>
    @endif
@endif
