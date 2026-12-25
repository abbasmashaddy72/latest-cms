@php
    // Filament 3 replaces a blank (including []) state with the default, which can be null.
    $state = $getState();
    $deliveries = is_iterable($state) ? $state : [];
@endphp

<div class="max-h-80 max-w-full min-w-0 overflow-auto">
    <table class="w-full min-w-[600px] table-fixed text-left text-sm">
        <thead>
            <tr>
                @foreach (['event', 'status', 'failure_code', 'sent_at'] as $column)
                    <th class="p-2">{{ __('developer::labels.issue.' . $column) }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($deliveries as $delivery)
                <tr class="border-t border-gray-200 dark:border-gray-700">
                    <td class="p-2 break-all">{{ data_get($delivery, 'event') ?? '—' }}</td>
                    <td class="p-2 break-all">@include ('developer::filament.partials.status-badge', ['value' => data_get($delivery, 'status')])</td>
                    <td class="p-2 break-all">{{ data_get($delivery, 'failure_code') ?? '—' }}</td>
                    <td class="p-2 break-all">{{ data_get($delivery, 'sent_at') ?? '—' }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="4" class="p-2 text-gray-500">{{ __('developer::blade.no_email_deliveries_recorded') }}</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>
