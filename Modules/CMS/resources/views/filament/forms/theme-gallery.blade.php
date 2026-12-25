<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div
        x-data="{
            selected: $wire.$entangle({{ \Illuminate\Support\Js::from($getStatePath()) }}).live,
            displayMode: 'light',
            themeGroup: 'webflow',
            busy: null,
            async choose(key, preview) {
                this.busy = key;
                try {
                    await $wire.$set({{ \Illuminate\Support\Js::from($getStatePath()) }}, key);
                    if (preview) window.dispatchEvent(new CustomEvent('cms-preview-open'));
                } finally {
                    this.busy = null;
                }
            },
        }"
        class="space-y-4"
        data-cms-theme-gallery>
        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="max-w-2xl text-sm text-gray-500 dark:text-gray-400">{{ __('cms::labels.website.theme_gallery_help') }}</p>
            <div class="inline-flex rounded-lg border border-gray-200 p-1 dark:border-gray-700" role="group" aria-label="{{ __('cms::labels.website.preview_variant') }}">
                <button
                    type="button"
                    x-on:click="displayMode = 'light'"
                    x-bind:aria-pressed="displayMode === 'light'"
                    :class="displayMode === 'light' ? 'bg-primary-600 text-white' : 'text-gray-700 dark:text-gray-200'"
                    class="rounded-md px-3 py-1 text-xs font-medium">
                    {{ __('cms::labels.website.light') }}
                </button>
                <button
                    type="button"
                    x-on:click="displayMode = 'dark'"
                    x-bind:aria-pressed="displayMode === 'dark'"
                    :class="displayMode === 'dark' ? 'bg-primary-600 text-white' : 'text-gray-700 dark:text-gray-200'"
                    class="rounded-md px-3 py-1 text-xs font-medium">
                    {{ __('cms::labels.website.dark') }}
                </button>
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-2" role="group" aria-label="{{ __('cms::labels.website.theme_preset') }}">
            @foreach (['webflow' => 'theme_filter_webflow', 'original' => 'theme_filter_original', 'all' => 'theme_filter_all'] as $group => $label)
                <button
                    type="button"
                    x-on:click="themeGroup = {{ \Illuminate\Support\Js::from($group) }}"
                    :aria-pressed="themeGroup === {{ \Illuminate\Support\Js::from($group) }}"
                    :class="themeGroup === {{ \Illuminate\Support\Js::from($group) }} ? 'bg-primary-600 text-white' : 'bg-white text-gray-700 dark:bg-gray-900 dark:text-gray-200'"
                    class="rounded-lg border border-gray-200 px-3 py-2 text-sm font-medium dark:border-gray-700">
                    {{ __('cms::labels.website.' . $label) }}
                </button>
            @endforeach
        </div>
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($themes as $key => $theme)
                <article
                    x-show="themeGroup === 'all' || themeGroup === {{ \Illuminate\Support\Js::from($theme['group']) }}"
                    class="overflow-hidden rounded-xl border-2 bg-white shadow-sm transition hover:shadow-md dark:bg-gray-900"
                    :class="selected === {{ \Illuminate\Support\Js::from($key) }} ? 'border-primary-600 ring-2 ring-primary-500/25' : 'border-gray-200 dark:border-gray-700'">
                    <div
                        class="relative isolate h-44 overflow-hidden p-3"
                        :style="{backgroundImage: displayMode === 'dark' ? {{ \Illuminate\Support\Js::from($theme['background']['dark']) }} : {{ \Illuminate\Support\Js::from($theme['background']['light']) }}, backgroundSize: {{ \Illuminate\Support\Js::from($theme['background']['size'] ?? 'cover') }}, backgroundColor: displayMode === 'dark' ? {{ \Illuminate\Support\Js::from($theme['background']['dark_color']) }} : {{ \Illuminate\Support\Js::from($theme['background']['light_color']) }}, color: displayMode === 'dark' ? '#f8fafc' : '#0f172a'}"
                        aria-hidden="true">
                        <div
                            class="relative mx-auto h-full w-full max-w-xs overflow-hidden rounded-lg border border-current/10 shadow-lg"
                            :style="{backgroundColor: displayMode === 'dark' ? '#0f172acc' : '#ffffffdd', borderRadius: {{ \Illuminate\Support\Js::from($theme['radius']) }} + 'px'}">
                            <div class="flex h-7 items-center justify-between border-b border-current/10 px-3 text-[8px] font-semibold">
                                <span class="flex items-center gap-1"><span class="inline-block h-2 w-2 rounded-sm" style="background-color:{{ $theme['primary'] }}"></span>Insure360</span>
                                <span class="opacity-70">Home &nbsp; About &nbsp; Contact</span>
                            </div>
                            <div class="px-4 pt-4">
                                <span class="text-[8px] font-bold tracking-widest uppercase" style="color:{{ $theme['primary'] }}">Insurance platform</span>
                                <div class="mt-1 text-lg leading-tight font-bold">Better coverage.<br />Clearer decisions.</div>
                                <div class="mt-1.5 h-1 w-3/4 rounded bg-current opacity-20"></div>
                                <div class="mt-1 h-1 w-1/2 rounded bg-current opacity-15"></div>
                                @php
                                    $hex = ltrim($theme['primary'], '#');
                                    $channels = array_map(static function (string $channel): float {
                                        $value = hexdec($channel) / 255;
                                        return $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
                                    }, str_split($hex, 2));
                                    $luminance = 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
                                    $buttonInk = $luminance > 0.179 ? '#0f172a' : '#ffffff';
                                @endphp
                                <div class="mt-3 inline-block rounded px-3 py-1 text-[8px] font-semibold" style="background-color:{{ $theme['primary'] }};color:{{ $buttonInk }}">
                                    Explore services →
                                </div>
                                <div class="mt-3 flex gap-1.5">
                                    @foreach ([0, 1, 2] as $index)
                                        <div class="h-6 flex-1 rounded border border-current/10" :style="{ backgroundColor: displayMode === 'dark' ? '#1e293bd9' : '#ffffffe8' }">
                                            <span class="m-1 block h-1 w-1/2 rounded" style="background-color:{{ $theme['accent'] }}"></span>
                                            <span class="mx-1 block h-1 w-3/4 rounded bg-current opacity-10"></span>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="flex flex-wrap items-center gap-2 px-3 py-3">
                        <div class="min-w-0 flex-1">
                            <div class="flex items-center gap-2 text-sm font-semibold text-gray-950 dark:text-white">
                                {{ $theme['name'] }}
                                <span
                                    x-show="selected === {{ \Illuminate\Support\Js::from($key) }}"
                                    x-cloak
                                    class="bg-primary-50 text-primary-700 dark:bg-primary-900/30 dark:text-primary-300 rounded px-1.5 py-0.5 text-[10px]">{{ __('cms::blade.theme_gallery_label') }}</span>
                            </div>
                            <div class="mt-1 flex items-center gap-1 text-[11px] text-gray-500 dark:text-gray-400">
                                <span class="inline-block h-3 w-3 rounded-full border border-black/10" style="background-color:{{ $theme['primary'] }}"></span>
                                <span class="inline-block h-3 w-3 rounded-full border border-black/10" style="background-color:{{ $theme['accent'] }}"></span>
                                @foreach (array_slice($theme['palette'], 2) as $swatch)
                                    <span class="inline-block h-3 w-3 rounded-full border border-black/10" style="background-color:{{ $swatch }}" aria-hidden="true"></span>
                                @endforeach
                                <span class="ms-1">{{ ucfirst($theme['surface']) }} · {{ ucfirst($theme['mode']) }}</span>
                            </div>
                            @if ($theme['group'] === 'webflow')
                                <span class="mt-1 block text-[10px] text-gray-500 dark:text-gray-400">{{
                                    __(
                                        'cms::labels.website.' . ($theme['palette_source'] === 'exact' ? 'theme_palette_exact' : 'theme_palette_approximate'),
                                    )
                                }}</span>
                            @endif
                        </div>
                        <button
                            type="button"
                            x-on:click="choose({{ \Illuminate\Support\Js::from($key) }}, false)"
                            x-bind:disabled="busy !== null"
                            class="rounded-lg border border-gray-300 px-2.5 py-2 text-xs font-medium text-gray-700 hover:bg-gray-50 disabled:opacity-50 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-800">
                            {{ __('cms::labels.website.select_theme') }}
                        </button>
                        <button
                            type="button"
                            x-on:click="choose({{ \Illuminate\Support\Js::from($key) }}, true)"
                            x-bind:disabled="busy !== null"
                            class="bg-primary-600 hover:bg-primary-500 rounded-lg px-2.5 py-2 text-xs font-semibold text-white disabled:opacity-50">
                            {{ __('cms::labels.website.preview_theme') }}
                        </button>
                    </div>
                </article>
            @endforeach
        </div>
    </div>
</x-dynamic-component>
