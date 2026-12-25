<x-filament-panels::page>
    <x-filament::section heading="{{ __('developer::navigations.engineering_operations_heading') }}">
        <p class="text-sm">{{ __('developer::blade.operations_dashboard_scope_help') }}</p>
    </x-filament::section>
    @if ($profilePreview)
        <x-filament::section heading="{{ __('developer::blade.horizon_configuration_preview_heading') }}">
            <p class="text-sm">{{ __('developer::blade.worker_profile_deployment_help') }}</p>
            <pre class="text-sm break-words whitespace-pre-wrap">{{ json_encode($profilePreview, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</pre>
        </x-filament::section>
    @endif
    @php
        $healthStatistics = [];
        $healthDetails = [];
        foreach ($health as $label => $value) {
            $details = $value;
            if (is_array($value) && is_string($value['status'] ?? null)) {
                $healthStatistics[] = [
                    'label' => \Illuminate\Support\Str::headline($label),
                    'value' => \Modules\Developer\Enums\OperationalStatusEnum::labelFor($value['status']),
                    'color' => \Modules\Developer\Enums\OperationalStatusEnum::colorFor($value['status']),
                    'description' => $value['reason'] ?? null,
                    'icon' => 'heroicon-o-signal',
                ];
                unset($details['status'], $details['reason']);
            }
            foreach (
                match ($label) {
                    'horizon' => ['masters', 'worker_processes'],
                    'performance' => ['open'],
                    default => [],
                }
                as $field
            ) {
                if (isset($value[$field])) {
                    $healthStatistics[] = [
                        'label' => \Illuminate\Support\Str::headline($label . ' ' . $field),
                        'value' => $value[$field],
                        'color' => $label === 'performance' && $value[$field] > 0 ? 'warning' : 'info',
                        'icon' => 'heroicon-o-chart-bar',
                    ];
                    unset($details[$field]);
                }
            }
            if ($label === 'incidents' && is_numeric($value)) {
                $healthStatistics[] = [
                    'label' => \Illuminate\Support\Str::headline($label),
                    'value' => $value,
                    'color' => $value > 0 ? 'warning' : 'success',
                    'icon' => 'heroicon-o-exclamation-triangle',
                ];
                continue;
            }
            if ($details !== []) {
                $healthDetails[$label] = $details;
            }
        }
    @endphp
    @livewire (\Modules\Filament\Widgets\StatisticsOverview::class, ['statistics' => $healthStatistics], key('engineering-health-statistics'))
    <div class="grid gap-6 lg:grid-cols-2">
        @foreach ($healthDetails as $label => $value)
            <x-filament::section :heading="\Illuminate\Support\Str::headline($label)">
                @if (is_array($value))
                    <div class="space-y-3">
                        @if (isset($value['status']) && is_string($value['status']))
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="text-xs font-medium text-gray-500 dark:text-gray-400">{{ __('developer::dashboard.monitor.status') }}</span>
                                @include ('developer::filament.partials.status-badge', ['value' => $value['status']])
                            </div>
                        @endif
                        @if (is_string($value['reason'] ?? null))
                            <p class="text-sm text-gray-600 dark:text-gray-300">{{ $value['reason'] }}</p>
                        @endif
                        @foreach ($value as $key => $detail)
                            @continue (in_array($key, ['status', 'reason'], true) || is_array($detail) || is_object($detail))
                            <div class="flex flex-wrap gap-2 text-sm">
                                <span class="font-medium text-gray-500 dark:text-gray-400">{{ \Illuminate\Support\Str::headline((string) $key) }}:</span>
                                <span class="break-all text-gray-900 dark:text-gray-100">{{
                                    is_bool($detail)
                                        ? ($detail
                                            ? __('filament-infrastructure::labels.yes')
                                            : __('filament-infrastructure::labels.no'))
                                        : $detail ?? '—'
                                }}</span>
                            </div>
                        @endforeach
                        @if (is_iterable($value['supervisors'] ?? null))
                            <div class="space-y-2 border-t border-gray-200 pt-3 dark:border-gray-700">
                                <p class="text-xs font-semibold text-gray-600 dark:text-gray-300">{{ __('developer::dashboard.monitor.supervisors') }}</p>
                                @forelse ($value['supervisors'] as $supervisor)
                                    <div class="flex flex-wrap items-center gap-2 rounded-lg bg-gray-50 px-3 py-2 text-sm dark:bg-gray-900">
                                        <span class="font-medium">{{ data_get($supervisor, 'name', '—') }}</span>
                                        @include ('developer::filament.partials.status-badge', ['value' => data_get($supervisor, 'status')])
                                    </div>
                                @empty
                                    <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('developer::dashboard.monitor.no_records') }}</p>
                                @endforelse
                            </div>
                        @endif
                        <details class="rounded-lg border border-gray-200 p-3 dark:border-gray-700">
                            <summary class="cursor-pointer text-xs font-medium text-gray-600 dark:text-gray-300">
                                {{ __('developer::dashboard.monitor.technical_details') }}
                            </summary>
                            <pre
                                class="mt-3 overflow-x-auto text-xs break-all whitespace-pre-wrap text-gray-600 dark:text-gray-300"
                                >{{ json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) }}</pre
                            >
                        </details>
                    </div>
                @else
                    <p class="text-sm break-all text-gray-700 dark:text-gray-300">{{ $value ?? '—' }}</p>
                @endif
            </x-filament::section>
        @endforeach
    </div>
</x-filament-panels::page>
