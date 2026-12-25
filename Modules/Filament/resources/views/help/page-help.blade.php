<div data-ux-help wire:key="{{ $help['id'] }}" x-data="{ active: {{ \Illuminate\Support\Js::from($help['active']) }} }">
    <x-filament::modal :id="$help['id']" width="3xl" slide-over sticky-header teleport="body" class="relative z-60">
        <x-slot name="trigger">
            <x-filament::icon-button icon="heroicon-o-question-mark-circle" color="gray" :label="__('filament-infrastructure::labels.help.button') . ': ' . $help['title']" />
        </x-slot>
        <x-slot name="heading">
            {{ $help['title'] }}
        </x-slot>
        <p class="text-xs text-gray-500 dark:text-gray-400">{{ $help['module'] }} · {{ __('Help') }}</p>
        <nav aria-label="{{ __('Help sections') }}" class="flex flex-wrap gap-2">
            @foreach ($help['toc'] as $section)
                <button
                    type="button"
                    x-on:click="active = {{ \Illuminate\Support\Js::from($section['id']) }}; $refs.content.querySelector('#' + active)?.scrollIntoView({ block: 'start' }); $refs.content.querySelector('#' + active)?.focus({ preventScroll: true })"
                    :class="active === {{ \Illuminate\Support\Js::from($section['id']) }} ? 'bg-primary-50 dark:bg-primary-500/10' : ''"
                    :aria-current="active === {{ \Illuminate\Support\Js::from($section['id']) }} ? 'location' : null"
                    class="rounded-lg px-2 py-1 text-sm font-medium text-gray-700 ring-1 ring-gray-200 hover:bg-gray-100 focus-visible:outline-2 focus-visible:outline-offset-2 dark:text-gray-200 dark:ring-gray-700 dark:hover:bg-gray-800">
                    {{ $section['title'] }}
                </button>
            @endforeach
        </nav>
        <div
            x-ref="content"
            x-on:x-modal-opened.window="if ($event.detail.id === {{ \Illuminate\Support\Js::from($help['id']) }}) { $nextTick(() => $refs.content.querySelector('#' + active)?.scrollIntoView({ block: 'start' })) }"
            class="[&_section]:scroll-mt-3 [&_section]:py-3 [&_h2]:pb-2 [&_h2]:text-lg [&_h2]:font-semibold [&_h3]:py-2 [&_h3]:font-semibold [&_p]:py-2 [&_ul]:list-disc [&_ul]:ps-5 [&_ol]:list-decimal [&_ol]:ps-5 [&_li]:py-1 [&_a]:underline [&_blockquote]:border-s-2 [&_blockquote]:border-gray-300 [&_blockquote]:ps-3 dark:[&_blockquote]:border-gray-600 [&_img]:h-auto [&_img]:max-w-full [&_img]:rounded-lg [&_table]:w-full [&_th]:p-2 [&_td]:p-2 max-h-[70dvh] overflow-y-auto text-sm leading-relaxed text-gray-700 dark:text-gray-200">
            {{ $help['html'] }}
            @if (!empty($help['related']))
                <aside aria-label="{{ __('Related help') }}" class="border-t border-gray-200 pt-3 dark:border-gray-700">
                    <h2>{{ __('Related help') }}</h2>
                    @foreach ($help['related'] as $related)
                        <details class="py-2">
                            <summary class="cursor-pointer font-medium">{{ $related['title'] }}</summary>
                            {{ $related['html'] }}
                        </details>
                    @endforeach
                </aside>
            @endif
        </div>
    </x-filament::modal>
</div>
