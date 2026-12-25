<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div
        x-data="{ selected: $wire.$entangle({{ \Illuminate\Support\Js::from($getStatePath()) }}).live, displayMode: 'light', backgroundType: $wire.$entangle({{ \Illuminate\Support\Js::from(preg_replace('/background_preset$/', 'background_type', $getStatePath())) }}).live }"
        class="space-y-3"
        data-cms-background-gallery>
        <div class="flex items-center justify-between gap-2">
            <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('cms::labels.website.background_gallery_help') }}</p>
            <div class="inline-flex rounded-lg border border-gray-200 p-1 dark:border-gray-700" role="group" aria-label="{{ __('cms::labels.website.preview_variant') }}">
                <button
                    type="button"
                    x-on:click="displayMode = 'light'"
                    x-bind:aria-pressed="displayMode === 'light'"
                    :class="displayMode === 'light' ? 'bg-primary-600 text-white' : 'text-gray-700 dark:text-gray-200'"
                    class="rounded px-2 py-1 text-xs">
                    {{ __('cms::labels.website.light') }}
                </button>
                <button
                    type="button"
                    x-on:click="displayMode = 'dark'"
                    x-bind:aria-pressed="displayMode === 'dark'"
                    :class="displayMode === 'dark' ? 'bg-primary-600 text-white' : 'text-gray-700 dark:text-gray-200'"
                    class="rounded px-2 py-1 text-xs">
                    {{ __('cms::labels.website.dark') }}
                </button>
            </div>
        </div>
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-4">
            @foreach ($backgrounds as $key => $background)
                <button
                    type="button"
                    x-show="backgroundType === {{ \Illuminate\Support\Js::from($background['type']) }}"
                    x-cloak
                    x-on:click="selected = {{ \Illuminate\Support\Js::from($key) }}"
                    x-bind:aria-pressed="selected === {{ \Illuminate\Support\Js::from($key) }}"
                    :class="selected === {{ \Illuminate\Support\Js::from($key) }} ? 'border-primary-600 ring-2 ring-primary-500/25' : 'border-gray-200 dark:border-gray-700'"
                    class="overflow-hidden rounded-lg border-2 bg-white text-left shadow-sm transition hover:shadow-md dark:bg-gray-900">
                    <span
                        class="block h-24"
                        :style="{ backgroundImage: displayMode === 'dark' ? {{ \Illuminate\Support\Js::from($background['dark']) }} : {{ \Illuminate\Support\Js::from($background['light']) }}, backgroundSize: {{ \Illuminate\Support\Js::from($background['size'] ?? 'cover') }}, backgroundColor: displayMode === 'dark' ? {{ \Illuminate\Support\Js::from($background['dark_color']) }} : {{ \Illuminate\Support\Js::from($background['light_color']) }}}"></span>
                    <span class="flex items-center justify-between gap-2 px-2 py-2 text-xs font-medium text-gray-900 dark:text-white">
                        {{ $background['label'] }}
                        <span x-show="selected === {{ \Illuminate\Support\Js::from($key) }}" x-cloak class="text-primary-600" aria-hidden="true">✓</span>
                    </span>
                </button>
            @endforeach
        </div>
    </div>
</x-dynamic-component>
