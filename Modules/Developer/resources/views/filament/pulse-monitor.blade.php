<x-filament-panels::page>
    <div wire:poll.30s class="space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('developer::dashboard.monitor.pulse_description') }}</p>
            <div class="flex flex-wrap items-center gap-2">
                <span class="text-xs text-gray-500 dark:text-gray-400">{{ __('developer::dashboard.monitor.period') }}</span>
                @foreach (['1_hour' => '1h', '6_hours' => '6h', '24_hours' => '24h', '7_days' => '7d'] as $value => $label)
                    <x-filament::button size="xs" :color="$period === $value ? 'primary' : 'gray'" :outlined="$period !== $value" wire:click="selectPeriod('{{ $value }}')">
                        {{ $label }}
                    </x-filament::button>
                @endforeach
                <span class="ml-2 text-xs text-gray-500 dark:text-gray-400">{{ $snapshot['measured_at'] }}</span>
            </div>
        </div>

        @if ($snapshot['error'])
            <x-filament::section>
                <div class="text-danger-600 dark:text-danger-400 flex items-center gap-3">
                    <x-heroicon-o-exclamation-triangle class="h-5 w-5 shrink-0" />
                    <span>{{ $snapshot['error'] }}</span>
                </div>
            </x-filament::section>
        @else
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                @foreach (['slow_request', 'slow_query', 'exception', 'slow_job', 'slow_outgoing_request', 'cache_hit', 'cache_miss'] as $type)
                    <x-report.card
                        :color="$type === 'exception' ? (($snapshot['totals'][$type] ?? 0) > 0 ? 'danger' : 'success') : ($type === 'cache_hit' ? 'success' : 'warning')"
                        :label="
                            match ($type) {
        'slow_request' => __('developer::dashboard.monitor.types.slow_request'),
        'slow_query' => __('developer::dashboard.monitor.types.slow_query'),
        'exception' => __('developer::dashboard.monitor.types.exception'),
        'slow_job' => __('developer::dashboard.monitor.types.slow_job'),
        'slow_outgoing_request' => __('developer::dashboard.monitor.types.slow_outgoing_request'),
        'cache_hit' => __('developer::dashboard.monitor.types.cache_hit'),
        'cache_miss' => __('developer::dashboard.monitor.types.cache_miss'),
        'user_request' => __('developer::dashboard.monitor.types.user_request'),
        'user_job' => __('developer::dashboard.monitor.types.user_job'),
        'queue_events' => __('developer::dashboard.monitor.types.queue_events'),
        default => abort(404),
    }
                        "
                        :value="number_format($snapshot['totals'][$type] ?? 0)"
                        :description="__('developer::dashboard.monitor.recorded_samples')" />
                @endforeach
            </div>
        @endif

        <div class="overflow-x-auto">
            <x-filament::tabs>
                @foreach (['overview', 'requests', 'queries', 'exceptions', 'jobs', 'cache', 'native'] as $id)
                    <x-filament::tabs.item :active="$tab === $id" wire:key="pulse-tab-{{ $id }}" wire:click="selectTab('{{ $id }}')">
                        {{
                            match ($id) {
                                'overview' => __('developer::dashboard.monitor.tabs.overview'),
                                'requests' => __('developer::dashboard.monitor.tabs.requests'),
                                'queries' => __('developer::dashboard.monitor.tabs.queries'),
                                'exceptions' => __('developer::dashboard.monitor.tabs.exceptions'),
                                'jobs' => __('developer::dashboard.monitor.tabs.jobs'),
                                'cache' => __('developer::dashboard.monitor.tabs.cache'),
                                'native' => __('developer::dashboard.monitor.tabs.native'),
                                default => abort(404),
                            }
                        }}
                    </x-filament::tabs.item>
                @endforeach
            </x-filament::tabs>
        </div>

        @if ($snapshot['error'])
            <x-filament::section><p class="text-sm text-gray-500">{{ __('developer::dashboard.monitor.check_native') }}</p></x-filament::section>
        @elseif ($tab === 'overview')
            <x-filament::section :heading="__('developer::dashboard.monitor.performance_overview')">
                <p class="text-sm leading-relaxed text-gray-600 dark:text-gray-400">{{ __('developer::dashboard.monitor.pulse_overview_detail') }}</p>
                <div class="mt-4 flex flex-wrap gap-2">
                    <x-filament::badge color="info">{{ __('developer::dashboard.monitor.sample_window', ['hours' => $snapshot['period_hours']]) }}</x-filament::badge>
                    <x-filament::badge color="gray">{{ __('developer::dashboard.monitor.read_only') }}</x-filament::badge>
                    <x-filament::badge :color="$snapshot['recording_enabled'] ? 'success' : 'warning'">{{
                        $snapshot['recording_enabled']
                            ? __('developer::dashboard.monitor.recording_enabled')
                            : __('developer::dashboard.monitor.recording_disabled')
                    }}</x-filament::badge>
                </div>
            </x-filament::section>
        @elseif ($tab === 'native')
            <x-filament::section :heading="__('developer::dashboard.monitor.native_cards')">
                <x-slot name="description">
                    {{ __('developer::dashboard.monitor.native_cards_detail') }}
                </x-slot>
                @if ($canEmbedNative)
                    <iframe
                        src="{{ $nativeUrl }}"
                        title="{{ __('developer::dashboard.monitor.native_cards') }}"
                        loading="lazy"
                        class="h-[950px] w-full rounded-lg border border-gray-200 bg-white dark:border-gray-700"
                        referrerpolicy="same-origin"></iframe>
                @else
                    <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('developer::dashboard.monitor.cross_domain') }}</p>
                    <a
                        href="{{ $nativeUrl }}"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="text-primary-600 underline">{{ __('developer::dashboard.monitor.open_native_pulse') }}</a>
                @endif
            </x-filament::section>
        @else
            <div class="grid gap-6 xl:grid-cols-2">
                @foreach ($snapshot['groups'] as $type => $rows)
                    <x-filament::section
                        :heading="
                            match ($type) {
        'slow_request' => __('developer::dashboard.monitor.types.slow_request'),
        'slow_query' => __('developer::dashboard.monitor.types.slow_query'),
        'exception' => __('developer::dashboard.monitor.types.exception'),
        'slow_job' => __('developer::dashboard.monitor.types.slow_job'),
        'slow_outgoing_request' => __('developer::dashboard.monitor.types.slow_outgoing_request'),
        'cache_hit' => __('developer::dashboard.monitor.types.cache_hit'),
        'cache_miss' => __('developer::dashboard.monitor.types.cache_miss'),
        'user_request' => __('developer::dashboard.monitor.types.user_request'),
        'user_job' => __('developer::dashboard.monitor.types.user_job'),
        'queue_events' => __('developer::dashboard.monitor.types.queue_events'),
        default => abort(404),
    }
                        ">
                        <x-slot name="description">
                            {{ __('developer::dashboard.monitor.sample_details') }}
                        </x-slot>
                        @include ('developer::filament.partials.monitor-table',
                            [
                                'rows' => $rows,
                                'columns' => [
                                    'key' => __('developer::dashboard.monitor.name'),
                                    'count' => __('developer::dashboard.monitor.samples'),
                                    'max' => $type === 'exception' ? __('developer::dashboard.monitor.last_seen') : __('developer::dashboard.monitor.max_value')
                                ]
                            ])
                    </x-filament::section>
                @endforeach
            </div>
        @endif
    </div>
</x-filament-panels::page>
