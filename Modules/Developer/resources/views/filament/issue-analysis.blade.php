@php
    // ViewEntry may return null when a computed state is blank.
    $report = $getState();
    $report = is_array($report) ? $report : [];
    $files = is_array($report['files'] ?? null) ? $report['files'] : [];
    $analyses = is_iterable($report['reports'] ?? null) ? $report['reports'] : [];
    $requests = is_iterable($report['requests'] ?? null) ? $report['requests'] : [];
@endphp
<div class="max-w-full min-w-0 space-y-4 overflow-hidden">
    <p class="text-sm text-gray-600 dark:text-gray-400">{{ __('developer::labels.issue.unverified') }}</p>
    @if ($files !== [])
        <h3 class="font-semibold">{{ __('developer::labels.issue.affected_files') }}</h3>
        <ul class="list-inside list-disc text-sm">
            @foreach ($files as $file)
                <li class="break-all">{{ $file }}</li>
            @endforeach
        </ul>
    @endif
    @forelse ($analyses as $analysis)
        <div class="max-w-full min-w-0 overflow-hidden">
            <x-filament::section>
                <x-slot name="heading">
                    #{{ data_get($analysis, 'id', '—') }} · {{ data_get($analysis, 'created_at', '—') }}
                </x-slot>
                @include ('developer::filament.partials.status-badge', ['value' => data_get($analysis, 'status', 'unknown')])
                <h4 class="mt-4 font-semibold">{{ __('developer::labels.issue.root_cause') }}</h4>
                <p class="text-sm whitespace-pre-wrap">{{ data_get($analysis, 'cause', '') }}</p>
                <p class="mt-2 text-sm">{{ __('developer::labels.issue.confidence') }}: {{ data_get($analysis, 'confidence', '—') }}</p>
                @php
                    $patches = data_get($analysis, 'patches');
                    $patches = is_array($patches) ? $patches : [];
                @endphp
                @if ($patches !== [])
                    <h4 class="mt-4 font-semibold">{{ __('developer::blade.suggested_patches_review_only') }}</h4>
                    @foreach ($patches as $patch)
                        <p class="mt-2 font-mono text-xs break-all">{{ data_get($patch, 'file', '—') }}</p>
                        <pre
                            class="max-h-96 max-w-full overflow-auto rounded-lg bg-gray-100 p-3 text-xs whitespace-pre dark:bg-gray-900"><code>{{ data_get($patch, 'diff', '') }}</code></pre>
                    @endforeach
                @endif
                @foreach (['solution' => 'recommendations', 'verification' => 'verification', 'risks' => 'risks'] as $field => $label)
                    <h4 class="mt-4 font-semibold">{{ __('developer::labels.issue.' . $label) }}</h4>
                    <ul class="list-inside list-disc text-sm">
                        @foreach (is_iterable(data_get($analysis, $field)) ? data_get($analysis, $field) : [] as $item)
                            <li class="whitespace-pre-wrap">{{ $item }}</li>
                        @endforeach
                    </ul>
                @endforeach
            </x-filament::section>
        </div>
    @empty
        <p class="text-sm">{{ __('developer::messages.issue.no_analysis') }}</p>
    @endforelse
    @foreach (['requests' => ['id', 'origin', 'status', 'attempts', 'failure_code', 'created_at']] as $kind => $columns)
        <h3 class="font-semibold">{{ __('developer::labels.issue.' . $kind) }}</h3>
        <div class="max-h-80 max-w-full overflow-auto">
            <table class="w-full min-w-[620px] table-fixed text-left text-sm">
                <thead>
                    <tr>
                        @foreach ($columns as $column)
                            <th class="p-2">{{ $column === 'id' ? '#' : __('developer::labels.issue.' . $column) }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody>
                    @forelse ($requests as $row)
                        <tr class="border-t border-gray-200 dark:border-gray-700">
                            @foreach ($columns as $column)
                                <td class="min-w-0 p-2 break-all">
                                    @if ($column === 'status')
                                        @include ('developer::filament.partials.status-badge', ['value' => data_get($row, $column)])
                                    @elseif ($column === 'failure_code' && data_get($row, 'failure_code'))
                                        <span class="font-medium">{{ \Modules\Developer\Services\IssueAnalysisAvailability::description(data_get($row, 'failure_code')) }}</span>
                                        <span class="block text-xs text-gray-500 dark:text-gray-400">{{ data_get($row, 'failure_code') }}</span>
                                    @elseif ($column === 'failure_code')
                                        —
                                    @else
                                        {{ data_get($row, $column) ?? '—' }}
                                    @endif
                                </td>
                            @endforeach
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ count($columns) }}" class="p-2 text-gray-500 dark:text-gray-400">{{ __('developer::blade.no_analysis_requests_recorded') }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endforeach
</div>
