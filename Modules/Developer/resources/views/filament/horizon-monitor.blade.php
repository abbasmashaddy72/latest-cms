<x-filament-panels::page>
    <div wire:poll.20s class="space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-3 text-sm text-gray-500 dark:text-gray-400">
            <span>{{ __('developer::dashboard.monitor.horizon_description') }}</span>
            <span>{{ __('developer::dashboard.monitor.measured_at') }}: {{ $snapshot['measured_at'] }}</span>
        </div>

        <div wire:loading.delay class="text-sm text-gray-500 dark:text-gray-400">{{ __('developer::blade.refreshing_queue_monitoring') }}</div>

        @if ($snapshot['error'])
            <x-filament::section>
                <div class="text-danger-600 dark:text-danger-400 flex items-center gap-3">
                    <x-heroicon-o-exclamation-triangle class="h-5 w-5 shrink-0" />
                    <span>{{ $snapshot['error'] }}</span>
                </div>
            </x-filament::section>
        @else
            @php ($stats = $snapshot['stats'])
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                @foreach ([
                        [
                            'label' => __('developer::dashboard.monitor.status'),
                            'value' => \Modules\Developer\Enums\OperationalStatusEnum::labelFor($stats['status']),
                            'hint' => $stats['masters'] . ' ' . __('developer::dashboard.monitor.masters')
                        ],
                        [
                            'label' => __('developer::dashboard.monitor.processes'),
                            'value' => number_format($stats['processes']),
                            'hint' => $stats['paused'] . ' ' . __('developer::dashboard.monitor.paused')
                        ],
                        [
                            'label' => __('developer::dashboard.monitor.jobs_per_minute'),
                            'value' => number_format($stats['jobs_per_minute'], 1),
                            'hint' => __('developer::dashboard.monitor.current_throughput')
                        ],
                        ['label' => __('developer::dashboard.monitor.wait'), 'value' => $stats['max_wait'] . 's', 'hint' => $stats['max_wait_queue']],
                        ['label' => __('developer::dashboard.monitor.recent_jobs'), 'value' => number_format($stats['recent_jobs']), 'hint' => __('developer::dashboard.monitor.retained_recent')],
                        ['label' => __('developer::dashboard.monitor.pending'), 'value' => number_format($stats['pending_jobs']), 'hint' => __('developer::dashboard.monitor.pending_jobs')],
                        ['label' => __('developer::dashboard.monitor.failures'), 'value' => number_format($stats['failed_jobs']), 'hint' => __('developer::dashboard.monitor.retained_failures')],
                        ['label' => __('developer::dashboard.monitor.supervisors'), 'value' => $stats['supervisors'], 'hint' => __('developer::dashboard.monitor.active_masters')]
                    ]
                    as $metric)
                    @if ($metric['label'] === __('developer::dashboard.monitor.status'))
                        <x-report.card
                            :label="$metric['label']"
                            :value="$metric['value']"
                            :color="\Modules\Developer\Enums\OperationalStatusEnum::colorFor($stats['status'])"
                            icon="heroicon-o-server"
                            :description="$metric['hint']" />
                    @else
                        <x-report.card
                            :color="
                                $metric['label'] === __('developer::dashboard.monitor.failures')
        ? ($stats['failed_jobs'] > 0
            ? 'danger'
            : 'success')
        : ($metric['label'] === __('developer::dashboard.monitor.pending') || $metric['label'] === __('developer::dashboard.monitor.wait')
            ? 'warning'
            : 'info')
                            "
                            :label="$metric['label']"
                            :value="$metric['value']"
                            :description="$metric['hint']" />
                    @endif
                @endforeach
            </div>
        @endif

        <div class="overflow-x-auto">
            <x-filament::tabs>
                @foreach (['overview', 'workload', 'supervisors', 'jobs', 'failed', 'metrics'] as $id)
                    <x-filament::tabs.item :active="$tab === $id" wire:key="horizon-tab-{{ $id }}" wire:click="selectTab('{{ $id }}')">
                        {{
                            match ($id) {
                                'overview' => __('developer::dashboard.monitor.tabs.overview'),
                                'workload' => __('developer::dashboard.monitor.tabs.workload'),
                                'supervisors' => __('developer::dashboard.monitor.tabs.supervisors'),
                                'jobs' => __('developer::dashboard.monitor.tabs.jobs'),
                                'failed' => __('developer::dashboard.monitor.tabs.failed'),
                                'metrics' => __('developer::dashboard.monitor.tabs.metrics'),
                                default => abort(404),
                            }
                        }}
                    </x-filament::tabs.item>
                @endforeach
            </x-filament::tabs>
        </div>

        @if ($snapshot['error'])
            <x-filament::section>
                <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('developer::dashboard.monitor.check_native') }}</p>
            </x-filament::section>
        @elseif ($tab === 'overview')
            <x-filament::section :heading="__('developer::dashboard.monitor.overview_heading')">
                <p class="text-sm leading-relaxed text-gray-600 dark:text-gray-400">{{ __('developer::dashboard.monitor.overview_detail') }}</p>
                <div class="mt-4 flex flex-wrap gap-2">
                    @include ('developer::filament.partials.status-badge', ['value' => $stats['status']])
                    <x-filament::badge color="gray">{{ __('developer::dashboard.monitor.read_only') }}</x-filament::badge>
                </div>
            </x-filament::section>
        @elseif ($tab === 'workload')
            <x-filament::section :heading="__('developer::dashboard.monitor.tabs.workload')">
                @include ('developer::filament.partials.monitor-table',
                    [
                        'rows' => $snapshot['rows'],
                        'columns' => [
                            'name' => __('developer::dashboard.monitor.queue'),
                            'length' => __('developer::dashboard.monitor.pending'),
                            'wait' => __('developer::dashboard.monitor.wait_seconds'),
                            'processes' => __('developer::dashboard.monitor.processes')
                        ]
                    ])
            </x-filament::section>
        @elseif ($tab === 'supervisors')
            <x-filament::section :heading="__('developer::dashboard.monitor.tabs.supervisors')">
                @include ('developer::filament.partials.monitor-table',
                    [
                        'rows' => $snapshot['rows'],
                        'columns' => [
                            'name' => __('developer::dashboard.monitor.name'),
                            'master' => __('developer::dashboard.monitor.master'),
                            'status' => __('developer::dashboard.monitor.status'),
                            'processes' => __('developer::dashboard.monitor.processes'),
                            'queues' => __('developer::dashboard.monitor.queues'),
                            'balance' => __('developer::dashboard.monitor.balance')
                        ]
                    ])
            </x-filament::section>
        @elseif (in_array($tab, ['jobs', 'failed'], true))
            <x-filament::section
                :heading="
                    match ($tab) {
        'jobs' => __('developer::dashboard.monitor.tabs.jobs'),
        'failed' => __('developer::dashboard.monitor.tabs.failed'),
        default => abort(404),
    }
                ">
                <x-slot name="description">
                    {{ __('developer::dashboard.monitor.job_list_limit') }}
                </x-slot>
                @include ('developer::filament.partials.monitor-table',
                    [
                        'rows' => $snapshot['rows'],
                        'columns' => [
                            'name' => __('developer::dashboard.monitor.job'),
                            'group' => __('developer::dashboard.monitor.group'),
                            'status' => __('developer::dashboard.monitor.status'),
                            'connection' => __('developer::dashboard.monitor.connection'),
                            'queue' => __('developer::dashboard.monitor.queue'),
                            'id' => __('developer::dashboard.monitor.job_id'),
                            ...$tab === 'failed' ? ['failed_at' => __('developer::dashboard.monitor.failed_at'), 'retried' => __('developer::dashboard.monitor.retried')] : []
                        ],
                        'retryEnabled' => $tab === 'failed' && $canManageHorizon
                    ])
            </x-filament::section>
        @elseif ($tab === 'metrics')
            <div class="grid gap-6 xl:grid-cols-2">
                <x-filament::section :heading="__('developer::dashboard.monitor.queue_metrics')">
                    @include ('developer::filament.partials.monitor-table',
                        [
                            'rows' => $snapshot['rows'],
                            'columns' => [
                                'name' => __('developer::dashboard.monitor.queue'),
                                'throughput' => __('developer::dashboard.monitor.throughput'),
                                'runtime' => __('developer::dashboard.monitor.runtime_ms')
                            ]
                        ])
                </x-filament::section>
                <x-filament::section :heading="__('developer::dashboard.monitor.job_metrics')">
                    @include ('developer::filament.partials.monitor-table',
                        [
                            'rows' => $snapshot['job_metrics'] ?? [],
                            'columns' => [
                                'name' => __('developer::dashboard.monitor.job'),
                                'throughput' => __('developer::dashboard.monitor.throughput'),
                                'runtime' => __('developer::dashboard.monitor.runtime_ms')
                            ]
                        ])
                </x-filament::section>
            </div>
        @endif
    </div>
</x-filament-panels::page>
