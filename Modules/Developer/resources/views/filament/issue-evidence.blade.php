@php
    $evidence = (array) ($getState() ?? []);
    $details = (array) ($evidence['details'] ?? []);
    $environment = (array) ($evidence['environment'] ?? ($details['environment'] ?? []));
    $trace = array_values(array_filter((array) ($details['trace'] ?? []), 'is_array'));
    $summary = [
        'module' => $evidence['module'] ?? null,
        'category' => $evidence['category'] ?? null,
        'operation' => $evidence['operation'] ?? null,
        'event' => $evidence['event'] ?? null,
        'result' => $evidence['outcome'] ?? ($evidence['result'] ?? null),
        'request_id' => $evidence['request_id'] ?? null,
        'correlation_id' => $evidence['correlation_id'] ?? null,
        'job_id' => $evidence['job_id'] ?? null,
        'actor_guard' => $evidence['actor_guard'] ?? null,
        'actor_id' => $evidence['actor_id'] ?? null,
        'release' => $evidence['release'] ?? null,
        'php' => $environment['php'] ?? null,
        'laravel' => $environment['laravel'] ?? null,
        'filament' => $environment['filament'] ?? null,
        'livewire_version' => $environment['livewire_version'] ?? null,
        'module_version' => $environment['module_version'] ?? null,
        'panel' => $evidence['panel'] ?? null,
        'exception_class' => $details['exception_class'] ?? null,
        'failure_code' => $details['failure_code'] ?? null,
        'error_category' => $details['error_category'] ?? null,
        'technical_symbol' => $details['technical_symbol'] ?? null,
        'sqlstate' => $details['sqlstate'] ?? null,
        'route' => $details['route'] ?? null,
        'route_template' => $details['route_template'] ?? null,
        'method' => $details['method'] ?? null,
        'status_code' => $details['status_code'] ?? null,
        'connection' => $details['connection'] ?? null,
        'query_operation' => $details['query_operation'] ?? null,
        'distinct_parameter_sets' => $details['distinct_parameter_sets'] ?? null,
        'count' => $details['count'] ?? null,
        'group_query_ms' => $details['group_query_ms'] ?? null,
        'caller_file' => $details['caller_file'] ?? null,
        'caller_line' => $details['caller_line'] ?? null,
        'source_file' => $details['source_file'] ?? null,
        'source_line' => $details['source_line'] ?? null,
    ];
@endphp
<div class="max-w-full min-w-0 space-y-4 overflow-hidden">
    <dl class="grid grid-cols-1 gap-3 text-sm md:grid-cols-2 xl:grid-cols-3">
        @foreach ($summary as $key => $value)
            @if (is_scalar($value) && $value !== '')
                <div class="min-w-0 rounded-lg border border-gray-200 p-3 dark:border-gray-700">
                    <dt class="text-xs font-medium tracking-wide text-gray-500 uppercase dark:text-gray-400">{{ str_replace('_', ' ', $key) }}</dt>
                    <dd class="mt-1 font-mono text-sm break-all text-gray-900 dark:text-gray-100">{{ $value }}</dd>
                </div>
            @endif
        @endforeach
    </dl>
    @if (isset($details['duration_ms']) || isset($details['query_count']) || isset($details['query_ms']))
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
            @foreach ([
                    'duration_ms' => __('developer::labels.evidence_metrics.duration'),
                    'query_count' => __('developer::labels.evidence_metrics.queries'),
                    'query_ms' => __('developer::labels.evidence_metrics.query_time')
                ]
                as $key => $label)
                @if (is_numeric($details[$key] ?? null))
                    <x-report.card :label="$label" :value="number_format((float) $details[$key], 2)" />
                @endif
            @endforeach
        </div>
    @endif
    @if ($trace !== [])
        <details class="max-w-full min-w-0 overflow-hidden rounded-lg border border-gray-200 p-3 dark:border-gray-700">
            <summary class="cursor-pointer text-sm font-semibold">{{ __('developer::blade.stack_trace_frames_label', ['value_1' => count($trace)]) }}</summary>
            <div class="mt-3 max-h-80 max-w-full overflow-auto">
                <table class="w-full min-w-[600px] table-fixed text-left text-xs">
                    <thead>
                        <tr class="border-b dark:border-gray-700">
                            <th class="p-2">#</th>
                            <th class="p-2">{{ __('developer::blade.file_and_line') }}</th>
                            <th class="p-2">{{ __('developer::blade.issue_evidence_call') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($trace as $frame)
                            <tr class="border-b border-gray-100 dark:border-gray-800">
                                <td class="p-2">{{ $loop->iteration }}</td>
                                <td class="p-2 font-mono break-all">{{ $frame['file'] ?? '—' }}:{{ $frame['line'] ?? '—' }}</td>
                                <td class="p-2 font-mono break-all">{{ ($frame['class'] ?? '') . ($frame['function'] ?? '') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </details>
    @endif
    @if ($details !== [])
        <details class="max-w-full min-w-0 overflow-hidden rounded-lg border border-gray-200 p-3 dark:border-gray-700">
            <summary class="cursor-pointer text-sm font-semibold">{{ __('developer::blade.additional_sanitized_evidence') }}</summary>
            <pre
                class="mt-3 max-h-96 max-w-full overflow-auto rounded-lg bg-gray-100 p-3 text-xs break-all whitespace-pre-wrap dark:bg-gray-900"><code>{{ json_encode($details, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) }}</code></pre>
        </details>
    @endif
</div>
