@php
    $state = $getState();
    $rows = is_iterable($state)
        ? collect($state)->map(fn($row): array => is_array($row) ? $row : (is_object($row) ? (array) $row : []))->filter(fn(array $row): bool => $row !== [])->values()->all()
        : [];
@endphp
@if ($rows === [])
    <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('developer::blade.no_entries_recorded') }}</p>
@else
    <div class="max-h-80 max-w-full min-w-0 overflow-auto rounded-lg border border-gray-200 dark:border-gray-700">
        <table class="w-full min-w-[620px] table-fixed text-left text-xs">
            <thead class="bg-gray-50 dark:bg-gray-800">
                <tr>
                    @foreach (array_keys($rows[0]) as $heading)
                        <th class="p-3 font-semibold">{{ $heading === 'local_error_url' ? __('developer::labels.evidence') : str_replace('_', ' ', ucfirst($heading)) }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr class="border-t border-gray-200 dark:border-gray-700">
                        @foreach ($row as $key => $value)
                            <td class="max-w-sm p-3 break-all">
                                @if ($key === 'local_error_url')
                                    <a
                                        href="{{ $value }}"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="text-primary-600 dark:text-primary-400 underline">{{ __('developer::actions.open_local_error') }}</a>
                                @elseif (in_array($key, ['state', 'status', 'severity'], true))
                                    @include ('developer::filament.partials.status-badge', ['value' => $value])
                                @else
                                    {{ is_scalar($value) ? $value : '—' }}
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
