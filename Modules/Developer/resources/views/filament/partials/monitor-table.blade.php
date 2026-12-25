@php ($retryEnabled = $retryEnabled ?? false)

@if (empty($rows))
    <div class="py-10 text-center">
        <x-heroicon-o-inbox class="mx-auto h-8 w-8 text-gray-400" />
        <p class="mt-3 text-sm font-medium text-gray-600 dark:text-gray-400">{{ __('developer::dashboard.monitor.no_records') }}</p>
    </div>
@else
    <div class="overflow-x-auto rounded-xl border border-gray-200 dark:border-gray-700">
        <table class="w-full divide-y divide-gray-200 text-left text-sm dark:divide-gray-700">
            <thead class="bg-gray-50 text-xs font-medium tracking-wide text-gray-500 uppercase dark:bg-gray-800 dark:text-gray-400">
                <tr>
                    @foreach ($columns as $label)
                        <th scope="col" class="px-4 py-3 whitespace-nowrap">{{ $label }}</th>
                    @endforeach
                    @if ($retryEnabled)
                        <th scope="col" class="px-4 py-3">{{ __('developer::dashboard.monitor.actions') }}</th>
                    @endif
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 bg-white dark:divide-gray-800 dark:bg-gray-900">
                @foreach ($rows as $row)
                    <tr class="hover:bg-gray-50 dark:hover:bg-gray-800/60">
                        @foreach ($columns as $key => $label)
                            <td class="max-w-sm px-4 py-3 align-top text-gray-700 dark:text-gray-200">
                                @php ($value = $row[$key] ?? null)
                                @if (in_array($key, ['status', 'last_status', 'group', 'severity'], true))
                                    @include ('developer::filament.partials.status-badge', ['value' => $value])
                                @elseif ($key === 'failed_at' && is_numeric($value))
                                    <span class="block whitespace-nowrap" title="{{ $value }}">
                                        {{
                                            \Carbon\Carbon::createFromTimestamp((int) $value, 'UTC')
                                                ->timezone(config('app.timezone'))
                                                ->format('d M Y, h:i:s A')
                                        }}
                                    </span>
                                @else
                                    <span class="block max-w-xs break-words" title="{{ $value ?? '' }}">
                                        {{ is_numeric($value) ? number_format((float) $value, str_contains((string) $value, '.') ? 1 : 0) : ($value ?: '—') }}
                                    </span>
                                @endif
                            </td>
                        @endforeach
                        @if ($retryEnabled)
                            <td class="px-4 py-3">
                                @if (!empty($row['id']))
                                    <x-filament::button
                                        size="xs"
                                        color="warning"
                                        icon="heroicon-o-arrow-path"
                                        wire:confirm="{{ __('developer::dashboard.monitor.retry_confirm') }}"
                                        wire:click="retryFailedJob({{ \Illuminate\Support\Js::from($row['id']) }})"
                                        wire:loading.attr="disabled">
                                        {{ __('developer::dashboard.monitor.retry') }}
                                    </x-filament::button>
                                @endif
                            </td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
